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
use PHPUnit\Framework\Attributes\Test;

/**
 * A script of the plugin turns on the detailed log of one part, and a page of
 * the site, in another process, sees it.
 *
 * @internal
 */
final class DebugLogCliTest extends MoodleSiteTestCase
{
    protected function tearDown(): void
    {
        self::script('orders', '--off');

        parent::tearDown();
    }

    #[Test]
    public function thePagesSeeWhatTheScriptTurnedOn(): void
    {
        $browser = $this->browserAs([]);
        $path = '/local/fixtureone/index.php/log/debug';
        self::assertSame(['orders' => false, 'invoices' => false], $browser->get($path)->json());

        [$code, $output] = self::script('orders', '--minutes=30');
        self::assertSame(0, $code, $output);
        self::assertStringContainsString('The detailed log of "orders" is on until', $output);
        self::assertSame(['orders' => true, 'invoices' => false], $browser->get($path)->json());

        self::assertSame(0, self::script('orders', '--off')[0]);
        self::assertSame(['orders' => false, 'invoices' => false], $browser->get($path)->json());
    }

    /**
     * @return array{int, string}
     */
    protected static function script(string ...$arguments): array
    {
        global $CFG;

        $pipes = [];
        $process = proc_open([PHP_BINARY, $CFG->dirroot . '/local/fixtureone/cli/debug_log.php', ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);

        return [proc_close($process), $output];
    }
}
