<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Log;

use Middag\Framework\Tests\Cases\Log\App\src\Line;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use Middag\Moodle\Tests\Cases\Host\PluginApplication;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stringable;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

/** @internal */
final class LogCasesTest extends MoodleTestCase
{
    /** The case of a broken log, l24, binds a class. Here the plugin gives the log when the container is ready. */
    #[Test]
    public function aLogGivenToTheReadyContainerIsReadAndStopsNobodyWhenItBreaks(): void
    {
        $log = new class extends AbstractLogger {
            public bool $broken = false;

            /** @var list<string> */
            public array $lines = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                if ($this->broken) {
                    throw new RuntimeException('The log is full.');
                }

                $this->lines[] = "{$level} {$message}";
            }
        };
        Line::$names = [];
        Line::$shapes = [];
        Line::$broken = false;
        Line::$request = null;
        Line::$fields = [];
        Line::$level = 'warning';
        Line::$message = 'order_refused';
        $application = new PluginApplication($this->project->directory, ['environment' => 'prod', 'logger' => $log]);
        $console = $application->console();
        $console->setAutoExit(false);
        $console->setCatchExceptions(false);
        $lost = ini_set('error_log', $this->project->directory . '/lost.log');

        try {
            $log->lines = [];
            $console->run(new ArrayInput(['command' => 'write']), new NullOutput());
            $application->kernel::get(LoggerInterface::class)->error('order_lost');
            self::assertSame(['warning order_refused', 'error order_lost'], $log->lines);

            $log->broken = true;
            $console->run(new ArrayInput(['command' => 'write']), new NullOutput());
            self::assertTrue(Line::$wentOn);
            $application->kernel::get(LoggerInterface::class)->error('order_lost');
        } finally {
            ini_set('error_log', (string) $lost);
        }

        self::assertSame(2, substr_count((string) file_get_contents($this->project->directory . '/lost.log'), 'was not written: RuntimeException.'));
    }

    protected static function set(): string
    {
        return 'log';
    }

    protected static function known(): array
    {
        return self::ofTheFramework('l30');
    }

    protected function adapter(array $suite, array $case, string $path): LogAdapter
    {
        return new LogAdapter($suite, $this->project);
    }
}
