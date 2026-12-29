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
use Middag\Moodle\Logging\ErrorLogLogger;
use Middag\Moodle\Logging\LineWriter;
use Middag\Moodle\Logging\OneLine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The error log record carries the exception and its trace without argument values.
 *
 * @internal
 */
#[CoversClass(OneLine::class)]
#[CoversClass(LineWriter::class)]
#[CoversClass(ErrorLogLogger::class)]
final class ErrorLogLoggerTraceTest extends TestCase
{
    private string $logFile;

    private false|string $previousLog;

    private false|string $previousIgnoreArgs;

    private false|string $previousParamMaxLen;

    protected function setUp(): void
    {
        $this->logFile = tempnam(sys_get_temp_dir(), 'middag-log');
        $this->previousLog = ini_set('error_log', $this->logFile);
        $this->previousIgnoreArgs = ini_set('zend.exception_ignore_args', '0');
        $this->previousParamMaxLen = ini_set('zend.exception_string_param_max_len', '15');
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->previousLog);
        ini_set('zend.exception_ignore_args', (string) $this->previousIgnoreArgs);
        ini_set('zend.exception_string_param_max_len', (string) $this->previousParamMaxLen);
        @unlink($this->logFile);
    }

    #[Test]
    public function theTraceHasNoArgumentValuesAndNothingIsEchoedToThePage(): void
    {
        $exception = $this->failing('s3cr3t');
        self::assertStringContainsString('s3cr3t', $exception->getTraceAsString());

        ob_start();
        (new ErrorLogLogger())->critical('boom', ['exception' => $exception, 'token' => 'ctx-value']);
        $echoed = ob_get_clean();

        $record = (string) file_get_contents($this->logFile);

        self::assertSame('', $echoed);
        self::assertStringNotContainsString('s3cr3t', $record);
        self::assertStringNotContainsString('ctx-value', $record);
        self::assertStringContainsString('[middag.critical] boom', $record);
        self::assertStringContainsString(RuntimeException::class . ': failed', $record);
        self::assertStringContainsString(__FILE__ . ':', $record);
        self::assertStringContainsString('failing()', $record);
        self::assertStringContainsString('#0 ', $record);
        self::assertStringContainsString('{main}', $record);
    }

    #[Test]
    public function aNumberThatIsNotOneEntersTheMessage(): void
    {
        (new ErrorLogLogger())->error('the average is {value}', ['value' => NAN]);

        $this->assertStringContainsString('the average is NAN', (string) file_get_contents($this->logFile));
    }

    #[Test]
    public function thePlaceholdersAreInterpolatedFromTheContext(): void
    {
        (new ErrorLogLogger())->warning('The library version guard of {kernel} failed: {message} ({count}, {on}, {missing}, {exception})', [
            'kernel' => 'Acme\Kernel',
            'message' => 'boom',
            'count' => 3,
            'on' => false,
            'exception' => new RuntimeException('cause'),
            'unused' => 'ctx-value',
        ]);

        $record = (string) file_get_contents($this->logFile);

        self::assertStringContainsString('[middag.warning] The library version guard of Acme\Kernel failed: boom (3, false, {missing}, {exception})', $record);
        self::assertStringContainsString(RuntimeException::class . ': cause', $record);
        self::assertStringNotContainsString('ctx-value', $record);
    }

    #[Test]
    public function aPreviousExceptionIsRecordedWithoutArgumentsToo(): void
    {
        $outer = new LogicException('outer', 0, $this->failing('s3cr3t'));

        (new ErrorLogLogger())->error('chain', ['exception' => $outer]);

        $record = (string) file_get_contents($this->logFile);

        self::assertStringNotContainsString('s3cr3t', $record);
        self::assertStringContainsString('Previous: ' . RuntimeException::class . ': failed', $record);
    }

    #[Test]
    public function aRecordWithoutExceptionIsUnchanged(): void
    {
        (new ErrorLogLogger())->info('plain');

        self::assertStringEndsWith("[middag.info] plain\n", (string) file_get_contents($this->logFile));
    }

    private function failing(string $secret): RuntimeException
    {
        try {
            $this->throwWith($secret);
        } catch (RuntimeException $runtimeException) {
            return $runtimeException;
        }

        self::fail('unreachable');
    }

    private function throwWith(string $secret): never
    {
        throw new RuntimeException('failed');
    }
}
