<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Logging;

use LogicException;
use Middag\Moodle\Logging\DebugLogCli;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * @internal
 */
#[CoversClass(DebugLogCli::class)]
#[RunTestsInSeparateProcesses]
final class DebugLogCliTest extends QueueTestCase
{
    #[Test]
    public function aPartIsTurnedOnAndOff(): void
    {
        \define('CLI_SCRIPT', true);

        [$code, $output] = $this->cli('orders', '--minutes=30');
        self::assertSame(0, $code, $output);
        self::assertStringContainsString('"orders" is on until', $output);

        [$code, $output] = $this->cli('orders', '--off');
        self::assertSame(0, $code, $output);
        self::assertStringContainsString('"orders" is off', $output);
    }

    #[Test]
    #[TestWith([['orders']])]
    #[TestWith([['orders', '--minutes=61']])]
    #[TestWith([['orders', '--minutes=0']])]
    public function aWrongTimeEndsWithTwo(array $arguments): void
    {
        \define('CLI_SCRIPT', true);

        self::assertSame(2, $this->cli(...$arguments)[0]);
    }

    #[Test]
    public function aCallWithNoPartFails(): void
    {
        \define('CLI_SCRIPT', true);

        [$code, $output] = $this->cli();
        self::assertNotSame(0, $code);
        self::assertStringContainsString('part', $output);
    }

    #[Test]
    public function aPageDoesNotRunIt(): void
    {
        $this->expectException(LogicException::class);

        $this->cli('orders', '--minutes=30');
    }

    /**
     * @return array{int, string}
     */
    private function cli(string ...$arguments): array
    {
        $output = new BufferedOutput();

        return [DebugLogCli::run(PluginAKernel::class, ['debug_log.php', ...array_values($arguments)], $output), $output->fetch()];
    }
}
