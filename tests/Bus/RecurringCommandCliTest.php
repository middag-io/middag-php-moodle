<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use LogicException;
use Middag\Moodle\Bus\OneCommandCli;
use Middag\Moodle\Bus\RecurringCommandCli;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Bus\Fixture\RecurringPingHandler;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * @internal
 */
#[CoversClass(RecurringCommandCli::class)]
#[CoversClass(OneCommandCli::class)]
#[RunTestsInSeparateProcesses]
final class RecurringCommandCliTest extends QueueTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RecurringPingHandler::reset();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_locks_held'], $GLOBALS['__middag_test_lock_factory_throws']);

        parent::tearDown();
    }

    #[Test]
    public function aCommandRunsNowWithNoUserAndTheLogSaysWhoAsked(): void
    {
        \define('CLI_SCRIPT', true);

        [$code, $output] = $this->cli('RecurringPing', '--by=Ana');

        self::assertSame(0, $code, $output);
        self::assertSame([0], RecurringPingHandler::$users);
        self::assertContains('Ana', array_column(array_column(RecordingLogger::$records, 'context'), 'by'));
    }

    #[Test]
    public function aFailureEndsWithOneAndHidesTheSecret(): void
    {
        \define('CLI_SCRIPT', true);
        RecurringPingHandler::$fail = true;

        [$code, $output] = $this->cli('RecurringPing');

        self::assertSame(1, $code);
        self::assertStringContainsString('ping failed', $output);
        self::assertStringNotContainsString('s3cr3t', $output);
    }

    #[Test]
    public function aWrongCallEndsWithTwo(): void
    {
        \define('CLI_SCRIPT', true);

        self::assertSame(2, $this->cli('NoSuchCommand')[0]);
        self::assertSame(2, $this->cli()[0]);
        self::assertSame(2, $this->cli('RecurringPing', '--no-such-option')[0]);
        self::assertSame(0, RecurringPingHandler::$runs);
    }

    #[Test]
    public function aPageDoesNotRunIt(): void
    {
        $this->expectException(LogicException::class);

        $this->cli('RecurringPing');
    }

    /**
     * @return array{int, string}
     */
    private function cli(string ...$arguments): array
    {
        $output = new BufferedOutput();

        return [RecurringCommandCli::run(PluginAKernel::class, ['run_recurring.php', ...array_values($arguments)], $output), $output->fetch()];
    }
}
