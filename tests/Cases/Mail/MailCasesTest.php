<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Mail;

use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;

/** @internal */
final class MailCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'mail';
    }

    protected static function known(): array
    {
        return [
            'm02' => new Known(Outcome::Missing, 'The failure reaches the caller, and the next sending goes. Moodle says only that it did not send, with no reason, so nobody knows how it ended nor if it is worth to send again.', [1 => ['outcome', 'again']]),
            'm03' => new Known(Outcome::Missing, 'Nobody knows how it ended, as the case asks. No error says if it is worth to send again, and Moodle writes the `Message-ID` itself.', [1 => ['again', 'message_id'], 2 => ['message_id']]),
            'm17' => new Known(Outcome::Fails, 'With the mail of the site off, the message is dropped and the sending ends as one that was taken. Only the log says it, each time.', [1 => ['outcome', 'code', 'again', 'refused']]),
        ];
    }

    protected function adapter(array $suite, array $case, string $path): MailAdapter
    {
        return new MailAdapter($suite, $this->project->directory);
    }
}
