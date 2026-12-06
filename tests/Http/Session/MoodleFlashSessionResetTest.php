<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Session;

use core\notification;
use core\session\manager;
use Middag\Moodle\Http\Session\MoodleFlashShareListener;
use Middag\Moodle\Http\Session\MoodleSessionStorage;
use Middag\Moodle\Tests\Http\Session\Fixture\SessionEntryTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * Moodle keeps `$SESSION->notifications` across its own session reset and
 * drops the rest of `$_SESSION`: a `\core\notification::add()` message made
 * before a logout reaches the next page, a `FlashBag` message does not.
 *
 * @internal
 */
#[CoversClass(MoodleFlashShareListener::class)]
#[CoversClass(MoodleSessionStorage::class)]
#[RunTestsInSeparateProcesses]
final class MoodleFlashSessionResetTest extends SessionEntryTestCase
{
    #[Test]
    public function aMoodleNotificationSurvivesTheResetAndAFlashBagMessageDoesNot(): void
    {
        $this->serveMain('/flash');
        notification::add('logged out', notification::SUCCESS);

        // Moodle's session reset (logout, terminate_current()).
        manager::init_empty_session();

        $body = json_decode((string) $this->serveMain('/page')->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame(['success' => ['logged out']], $body['flash']);
    }
}
