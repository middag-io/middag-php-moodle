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
use PhpToken;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * A plugin's db/*.php files never boot its kernel: none names it, each loads
 * in a fresh Moodle process with no kernel built, and including the plugin's
 * lib.php registers the autoloader and builds no kernel either.
 *
 * @internal
 */
#[CoversNothing]
final class DbFilesNeverBootTest extends MoodleSiteTestCase
{
    /** @var null|array{db: array<string, list<string>>, lib: array<string, array{autoloader: bool, kernels: list<string>}>} */
    private static ?array $report = null;

    #[Test]
    public function noDbFileCallsKernel(): void
    {
        $files = glob(__DIR__ . '/../Integration/fixtures/local_fixture*/db/*.php') ?: [];
        self::assertNotSame([], $files);

        foreach ($files as $file) {
            foreach (PhpToken::tokenize((string) file_get_contents($file)) as $token) {
                if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                    self::assertStringNotContainsStringIgnoringCase('Kernel', $token->text, $file);
                }
            }
        }
    }

    #[Test]
    public function everyDbFileLoadsWithoutAComposition(): void
    {
        $db = $this->report()['db'];
        self::assertArrayHasKey('local_fixtureone/db/access.php', $db);
        self::assertArrayHasKey('local_fixturetwo/db/caches.php', $db);

        foreach ($db as $file => $kernels) {
            self::assertSame([], $kernels, $file . ' built a kernel');
        }
    }

    #[Test]
    public function anIncludedEntryFileRegistersTheAutoloaderAndBuildsNoKernel(): void
    {
        foreach ($this->report()['lib'] as $component => $state) {
            self::assertTrue($state['autoloader'], $component . '/lib.php registered no autoloader');
            self::assertSame([], $state['kernels'], $component . '/lib.php built a kernel');
        }
    }

    /**
     * @return array{db: array<string, list<string>>, lib: array<string, array{autoloader: bool, kernels: list<string>}>}
     */
    private function report(): array
    {
        if (self::$report === null) {
            $output = [];
            $status = 0;
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/Probe/db-files-probe.php') . ' 2>&1', $output, $status);
            self::assertSame(0, $status, implode(PHP_EOL, $output));
            $decoded = json_decode((string) end($output), true);
            self::assertIsArray($decoded, implode(PHP_EOL, $output));
            self::$report = $decoded;
        }

        return self::$report;
    }
}
