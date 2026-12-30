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

use Middag\Moodle\Support\NotificationSupport;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * The simple notification as Moodle stores it: its text is what an e-mail has
 * for who reads no HTML (MAIL-06).
 *
 * @internal
 */
#[CoversClass(NotificationSupport::class)]
final class SimpleNotificationTest extends MoodleSiteTestCase
{
    #[Test]
    public function theTextHasNoMarkupAndANameAsItWasWritten(): void
    {
        global $CFG, $DB;

        $user = $this->userWith([]);
        // Moodle makes the e-mail and does not send it.
        $CFG->noemailever = true;
        $id = (new class extends NotificationSupport {
            protected static function defaultMessageName(): string
            {
                return 'instantmessage';
            }
        })::sendSimple('moodle', (int) $user->id, 'Grade', '<p>Hello, <a href="https://example.org/g">Ana &amp; Bia</a></p><p>1 &lt; 2</p>');
        unset($CFG->noemailever);

        self::assertNotNull($id);
        $sent = $DB->get_record('notifications', ['id' => $id], '*', MUST_EXIST);
        self::assertStringContainsString('Ana & Bia', $sent->fullmessage);
        self::assertStringContainsString('1 < 2', $sent->fullmessage);
        self::assertStringNotContainsString('<p>', $sent->fullmessage);
        self::assertSame((int) FORMAT_PLAIN, (int) $sent->fullmessageformat);
        self::assertStringContainsString('<p>Hello, <a', $sent->fullmessagehtml);
    }
}
