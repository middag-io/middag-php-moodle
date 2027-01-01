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

use Middag\Moodle\Bus\AbstractMessengerAdhocTask;
use Middag\Moodle\Bus\UnreadableRows;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommandHandler;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * An undecodable row is logged without its payload, the Worker does not run and
 * the task does not rethrow.
 *
 * @internal
 */
#[CoversClass(AbstractMessengerAdhocTask::class)]
#[RunTestsInSeparateProcesses]
#[CoversClass(UnreadableRows::class)]
final class AbstractMessengerAdhocTaskDecodeFailureTest extends QueueTestCase
{
    #[Test]
    #[DataProvider('rows')]
    public function anUndecodableRowIsLoggedWithoutPayloadAndTheTaskDoesNotRethrow(string $customData): void
    {
        $task = $this->craftRaw($customData);

        $task->execute();

        self::assertSame([], QueuedCommandHandler::$handled, 'no handler ran');
        self::assertSame([], LiveAdhocQueue::$claims);

        $errors = $this->logged('error');

        self::assertCount(1, $errors);
        self::assertStringContainsString('adhoc task ' . $task->get_id(), $errors[0]);
        self::assertStringNotContainsString('SECRET-PAYLOAD', $errors[0]);
        self::assertSame([], $this->logged('critical'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rows(): iterable
    {
        yield 'not json' => ['SECRET-PAYLOAD'];

        yield 'json without an envelope' => ['{"secret":"SECRET-PAYLOAD"}'];

        yield 'a class that is not a command' => ['{"body":"{\"x\":\"SECRET-PAYLOAD\"}","headers":{"type":"stdClass"},"transport":"async"}'];

        yield 'a body that is not json' => ['{"body":"SECRET-PAYLOAD{","headers":{"type":"Middag\\\Moodle\\\Tests\\\Bus\\\Fixture\\\QueuedCommand"},"transport":"async"}'];

        yield 'no transport' => ['{"body":"{\"value\":\"SECRET-PAYLOAD\"}","headers":{"type":"Middag\\\Moodle\\\Tests\\\Bus\\\Fixture\\\QueuedCommand"}}'];
    }
}
