<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The library runs no retention over the failure table: a consumer that wants
 * one writes its own scheduled task over `timecreated`. The only scheduled task
 * the library ships is the base of the recurring commands.
 *
 * @internal
 */
#[CoversNothing]
final class NoFailureRetentionInTheLibraryTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function theOnlyScheduledTaskIsTheRecurringCommandBase(): void
    {
        $tasks = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/\bextends\s+\\\?(?:core\\\task\\\)?scheduled_task\b|\bextends\s+scheduled_task\b/', self::codeOnly($code)) === 1) {
                $tasks[] = $path;
            }
        }

        self::assertSame(['src/Bus/AbstractRecurringCommandTask.php'], $tasks);
    }

    #[Test]
    public function noClassIsNamedAfterARetention(): void
    {
        $named = array_filter(array_keys(self::sources()), static fn (string $path): bool => preg_match('/Retention|Cleanup|Purge|Prune/i', basename($path)) === 1);

        self::assertSame([], array_values($named));
    }

    #[Test]
    public function theFailureTransportDeletesOnlyByIdOfAMessage(): void
    {
        $code = self::codeOnly(self::sources()['src/Bus/MoodleFailureTransport.php']);

        self::assertSame(1, substr_count($code, 'delete_records('), 'one delete, for ack and reject');
        self::assertStringNotContainsString('delete_records_select', $code);
        self::assertStringNotContainsString('timecreated <', $code, 'no age based removal');
    }
}
