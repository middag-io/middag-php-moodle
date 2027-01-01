<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Logging;

use DateTimeZone;
use JsonSerializable;
use Middag\Framework\Logging\Contract\SecretRedactorInterface;
use Middag\Framework\Logging\LogTrace;
use Middag\Framework\Observability\RequestId;
use Middag\Moodle\Logging\DebuggingWriter;
use Middag\Moodle\Logging\ErrorLogLogger;
use Middag\Moodle\Logging\LineWriter;
use Middag\Moodle\Logging\MoodleLogger;
use Middag\Moodle\Logging\OneLine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Stringable;

/**
 * Test MoodleLogger.
 *
 * The PSR-3 adapter delegates to Moodle's debugging() (stubbed in
 * tests/bootstrap.php, recording into $GLOBALS['__middag_test_debugging']) and,
 * for critical levels, to PHP error_log() — captured here via a temp file.
 *
 * @internal
 */
#[CoversClass(OneLine::class)]
#[CoversClass(LineWriter::class)]
#[CoversClass(MoodleLogger::class)]
#[CoversClass(DebuggingWriter::class)]
final class MoodleLoggerCoverageTest extends TestCase
{
    private MoodleLogger $logger;

    private string $errorLogFile;

    private false|string $previousErrorLog;

    protected function setUp(): void
    {
        $this->logger = new MoodleLogger();
        $GLOBALS['__middag_test_debugging'] = [];

        $this->errorLogFile = (string) tempnam(sys_get_temp_dir(), 'mdl-log-');
        $this->previousErrorLog = ini_set('error_log', $this->errorLogFile);
    }

    protected function tearDown(): void
    {
        if ($this->previousErrorLog !== false) {
            ini_set('error_log', $this->previousErrorLog);
        }
        @unlink($this->errorLogFile);
        unset($GLOBALS['__middag_test_debugging']);
    }

    #[Test]
    public function interpolatesScalarPlaceholderFromContext(): void
    {
        $this->logger->log('info', 'hello {name}', ['name' => 'world']);

        $this->assertSame('[middag.info] hello world', $this->lastDebugging()['message']);
    }

    #[Test]
    public function mapsInfoLevelToDeveloperDebuggingLevel(): void
    {
        $this->logger->log('info', 'x');

        $this->assertSame(DEBUG_DEVELOPER, $this->lastDebugging()['level']);
    }

    #[Test]
    public function mapsWarningLevelToNormalDebuggingLevel(): void
    {
        $this->logger->log('warning', 'x');

        $this->assertSame(DEBUG_NORMAL, $this->lastDebugging()['level']);
    }

    #[Test]
    public function unknownLevelFallsBackToDeveloperAndSkipsErrorLog(): void
    {
        $this->logger->log('trace', 'x');

        $this->assertSame(DEBUG_DEVELOPER, $this->lastDebugging()['level']);
        $this->assertSame('', $this->errorLogContents());
    }

    #[Test]
    public function criticalLevelAlsoWritesToErrorLog(): void
    {
        $this->logger->log('error', 'kaput');

        $this->assertStringContainsString('[middag.error] kaput', $this->errorLogContents());
    }

    #[Test]
    public function exceptionInPlaceholderIsInterpolatedToItsMessage(): void
    {
        $this->logger->log('error', 'failed: {exception}', ['exception' => new RuntimeException('boom')]);

        $this->assertSame('[middag.error] failed: boom', $this->lastDebugging()['message']);
    }

    #[Test]
    public function stringablePlaceholderIsInterpolated(): void
    {
        $value = new class implements Stringable {
            public function __toString(): string
            {
                return 'stringy';
            }
        };

        $this->logger->log('debug', 'v={val}', ['val' => $value]);

        $this->assertSame('[middag.debug] v=stringy', $this->lastDebugging()['message']);
    }

    #[Test]
    public function stringableLevelAndMessageAreCastToString(): void
    {
        $level = new class implements Stringable {
            public function __toString(): string
            {
                return 'notice';
            }
        };
        $message = new class implements Stringable {
            public function __toString(): string
            {
                return 'msg';
            }
        };

        $this->logger->log($level, $message);

        $this->assertSame('[middag.notice] msg', $this->lastDebugging()['message']);
    }

    #[Test]
    public function nonScalarPlaceholderIsLeftLiteralAndAppendedAsExtra(): void
    {
        $this->logger->log('debug', 'data={obj}', ['obj' => ['a' => 1]]);

        // {obj} stays literal (array is not scalar/Stringable/Throwable), and the
        // array is rendered as a JSON pair in the trailing extras bracket.
        $this->assertSame('[middag.debug] data={obj} [obj={"a":1}]', $this->lastDebugging()['message']);
    }

    #[Test]
    public function extraScalarAndThrowableContextRenderedAsPairs(): void
    {
        $this->logger->log('warning', 'msg', ['count' => 3, 'exception' => new RuntimeException('bad')]);

        $this->assertSame('[middag.warning] msg [count=3, exception=bad]', $this->lastDebugging()['message']);
    }

    #[Test]
    public function anObjectLeavesAMark(): void
    {
        $this->logger->log('info', 'plain', ['obj' => new stdClass(), 'at' => new DateTimeZone('UTC'), 'none' => null]);

        $this->assertStringStartsWith('[middag.info] plain [obj=[stdClass], at={"timezone_type":3', $this->lastDebugging()['message']);
    }

    #[Test]
    public function aValueThatBreaksOrThatHoldsItselfDoesNotCostTheLine(): void
    {
        $breaks = new class implements JsonSerializable {
            public function jsonSerialize(): never
            {
                throw new RuntimeException('no');
            }
        };
        $list = ['id' => 7];
        $list['self'] = &$list;

        $this->logger->log('info', 'saved', ['odd' => $breaks, 'list' => $list, 'count' => 3]);

        $this->assertStringContainsString('odd=[unreadable]', $this->lastDebugging()['message']);
        $this->assertStringContainsString('[the same list]', $this->lastDebugging()['message']);
        $this->assertStringEndsWith('count=3]', $this->lastDebugging()['message']);
    }

    #[Test]
    public function whatSomebodyTypedStaysInsideItsLine(): void
    {
        $typed = "Home\r\n[middag.error] forged\u{2028}x\0";
        $this->logger->log('error', 'name {name}', ['name' => $typed, 'other' => $typed]);
        ErrorLogLogger::filtered()->error('name {name}', ['name' => $typed, 'exception' => new RuntimeException($typed)]);

        $this->assertSame('[middag.error] name Home\r\n[middag.error] forged\u2028x\x00 [other=Home\r\n[middag.error] forged\u2028x\x00]', $this->lastDebugging()['message']);
        $this->assertDoesNotMatchRegularExpression('/^\[middag\.error\] forged/m', $this->errorLogContents());
        $this->assertStringNotContainsString("\u{2028}", $this->errorLogContents());
    }

    #[Test]
    public function aLineThatIsCutKeepsTheIdOfTheRequest(): void
    {
        $id = new RequestId();
        $id->set('req-7');
        $logger = new MoodleLogger(new LogTrace($id, '1.4.0', 'staging'));
        $logger->info('import_done', ['rows' => array_fill(0, 400, str_repeat('x', 100))]);

        $line = $this->lastDebugging()['message'];
        $this->assertLessThan(35_000, strlen((string) $line));
        $this->assertStringContainsString('"requestId":"req-7"', $line);
        $this->assertStringContainsString('"event":"import_done"', $line);
    }

    #[Test]
    #[DataProvider('oddValues')]
    public function noValueOfAFieldStopsWhoWrites(mixed $value, string $written): void
    {
        $this->logger->error('order_failed', ['value' => $value, 'order' => 9]);

        $this->assertSame('[middag.error] order_failed [value=' . $written . ', order=9]', $this->lastDebugging()['message']);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function oddValues(): iterable
    {
        $file = fopen('php://memory', 'r');
        $closed = fopen('php://memory', 'r');
        assert(is_resource($file) && is_resource($closed));
        fclose($closed);
        $list = ['id' => 1];
        $list['self'] = &$list;
        $object = new stdClass();
        $object->self = $object;

        yield 'a resource' => [$file, '[resource]'];

        yield 'a closed resource' => [$closed, '[resource (closed)]'];

        yield 'not a number' => [NAN, 'NAN'];

        yield 'infinite' => [INF, 'INF'];

        yield 'infinite, below zero' => [-INF, '-INF'];

        yield 'a text that is not UTF-8' => ["a\xffb", "a\xffb"];

        yield 'all of them in a list' => [['file' => $file, 'closed' => $closed, 'number' => NAN, 'text' => "a\xff", 'id' => 7], '{"file":"[resource]","closed":"[resource (closed)]","number":"NAN","text":"a\ufffd","id":7}'];

        yield 'an object that throws in JSON' => [new class implements JsonSerializable {
            public function jsonSerialize(): never
            {
                throw new RuntimeException('no');
            }
        }, '[unreadable]'];

        yield 'an object with nothing to say' => [new stdClass(), '[stdClass]'];

        yield 'an object of a class with no name' => [new class {}, '[class@anonymous]'];

        yield 'a list that has itself inside' => [$list, '{"id":1,"self":{"id":1,"self":"[the same list]"}}'];

        yield 'an object that has itself inside' => [$object, '{"self":"[circular]"}'];
    }

    #[Test]
    public function aNumberThatIsNotOneEntersTheMessageToo(): void
    {
        $this->logger->error('the average is {value}', ['value' => NAN]);

        $this->assertSame('[middag.error] the average is NAN', $this->lastDebugging()['message']);
    }

    #[Test]
    public function aRedactorThatFailsDoesNotStopWhoWrites(): void
    {
        $redactor = $this->createStub(SecretRedactorInterface::class);
        $redactor->method('redact')->willThrowException(new RuntimeException('the list of secrets is gone'));

        (new MoodleLogger(null, $redactor))->error('order_failed', ['order' => 9]);

        $this->assertStringContainsString('A line of level "error" was not written', $this->errorLogContents());
    }

    #[Test]
    public function aFieldWithANameOfTheTraceLeavesTheLineAndTheOthersStay(): void
    {
        $logger = new MoodleLogger(new LogTrace(new RequestId(), '1.4.0', 'staging'));
        $logger->info('import_done', ['version' => '9.9', 'environment' => 'mine', 'level' => 'mine', 'requestId' => 'mine', 'documentVersion' => '3']);

        $line = $this->lastDebugging()['message'];
        $this->assertStringContainsString('import_done [documentVersion=3] [_trace=', $line);
        $this->assertStringContainsString('"version":"1.4.0","environment":"staging"', $line);
        $this->assertStringNotContainsString('mine', $line);
    }

    /**
     * @param array<string, mixed> $context
     */
    #[Test]
    #[DataProvider('secrets')]
    public function aSecretReachesNeitherDebuggingNorTheErrorLog(string $message, array $context, string $kept): void
    {
        $this->logger->log('error', $message, $context);

        foreach ([$this->lastDebugging()['message'], $this->errorLogContents()] as $written) {
            $this->assertStringNotContainsString('s3cr3t', $written);
            $this->assertStringContainsString('[REDACTED]', $written);
            $this->assertStringContainsString($kept, $written);
        }
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string}>
     */
    public static function secrets(): iterable
    {
        yield 'in the message' => ['login with password=s3cr3t failed', [], 'failed'];

        yield 'under a secret key' => ['msg', ['api_key' => 's3cr3t', 'count' => 3], 'count=3'];

        yield 'under a secret key, in a placeholder' => ['sent {token} to the service', ['token' => 's3cr3t'], 'to the service'];

        yield 'in a nested array' => ['msg', ['request' => ['client_secret' => 's3cr3t', 'id' => 7]], '"id":7'];

        yield 'in the text of an exception' => ['msg', ['exception' => new RuntimeException('no route to https://robot:s3cr3t@service.example.test/v1')], 'service.example.test/v1'];

        yield 'in the text of an exception, in a placeholder' => ['failed: {exception}', ['exception' => new RuntimeException('Authorization: Bearer s3cr3tS3CR3T0 refused')], 'refused'];
    }

    /**
     * @return array{message: string, level: null|int}
     */
    private function lastDebugging(): array
    {
        $entries = $GLOBALS['__middag_test_debugging'];

        return end($entries);
    }

    private function errorLogContents(): string
    {
        return (string) file_get_contents($this->errorLogFile);
    }
}
