<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * Two cluster nodes of the site, each a new process with its own
 * `$CFG->localcachedir`: each compiles and dumps its own container, never
 * reads the other's, and a node that missed a purge drops its dump through
 * Moodle's `localcachedirpurged` mark on its next call.
 *
 * @internal
 */
#[CoversNothing]
final class ContainerDumpClusterTest extends MoodleSiteTestCase
{
    /** @var list<string> */
    private array $nodes = [];

    protected function tearDown(): void
    {
        foreach ($this->nodes as $node) {
            remove_dir($node);
        }

        parent::tearDown();
    }

    /**
     * One request of a node whose local cache directory is `$localcachedir`.
     *
     * @return array{path: string, kept: bool, compiled: bool, exists: bool}
     */
    public static function node(string $localcachedir, ?int $purgedAt = null, bool $late = false): array
    {
        $command = ['timeout', '120', PHP_BINARY, __DIR__ . '/Probe/container-dump-node.php', $localcachedir];

        if ($purgedAt !== null) {
            $command[] = (string) $purgedAt;

            if ($late) {
                $command[] = 'late';
            }
        }

        $pipes = [];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), $output . $errors);

        // @var array{path: string, kept: bool, compiled: bool, exists: bool}
        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    }

    #[Test]
    public function eachNodeCompilesItsOwnDump(): void
    {
        [$a, $b] = [$this->newNode(), $this->newNode()];

        foreach ([$a, $b] as $node) {
            $first = self::node($node);
            self::assertTrue($first['compiled']);
            self::assertStringStartsWith($node . '/', $first['path']);
            self::assertFileExists($first['path']);
        }

        self::assertFalse(self::node($a)['compiled'], 'the second request of a node reads its own dump');
    }

    #[Test]
    public function aNodeNeverReadsAnotherNodesDump(): void
    {
        [$a, $b] = [$this->newNode(), $this->newNode()];
        $dumpOfA = self::node($a)['path'];
        $before = (string) file_get_contents($dumpOfA);

        $onB = self::node($b);
        self::assertTrue($onB['compiled'], 'node B compiled although node A has a dump');
        self::assertNotSame($dumpOfA, $onB['path']);
        self::assertSame($before, file_get_contents($dumpOfA));
    }

    #[Test]
    public function aMissedPurgeIsAppliedOnTheNextCall(): void
    {
        $node = $this->newNode();
        $path = self::node($node)['path'];
        self::assertFileExists($path);

        // Another node purged after this node's last purge.
        touch($node . '/.lastpurged', time() - 120);
        $next = self::node($node, time() - 60);

        self::assertFalse($next['kept'], 'the dump survived the missed purge');
        self::assertTrue($next['compiled']);
        self::assertFileExists($path);
    }

    #[Test]
    public function aMissedPurgeAppliedAfterTheBootKeepsTheFreshDump(): void
    {
        $node = $this->newNode();
        $path = self::node($node)['path'];
        self::assertFileExists($path);

        // Another node purged after this node's last purge, and the request
        // uses the local cache directory only after the boot: the boot applies
        // the purge before it compiles, so Moodle's later call removes nothing.
        touch($node . '/.lastpurged', time() - 120);
        $next = self::node($node, time() - 60, true);

        self::assertTrue($next['compiled'], 'the boot read the dump of before the missed purge');
        self::assertTrue($next['exists'], 'the purge applied after the boot removed the fresh dump');
    }

    private function newNode(): string
    {
        $node = sys_get_temp_dir() . '/it-node-' . bin2hex(random_bytes(4));
        $this->nodes[] = $node;

        return $node;
    }
}
