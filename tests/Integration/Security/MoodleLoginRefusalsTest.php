<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Security;

use context_system;
use core\session\manager;
use Middag\Moodle\Tests\Integration\Fixture\HttpAnswer;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\SiteBrowser;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use stdClass;

/**
 * A logged-in user whom Moodle still holds at a step (a forced password
 * change, an incomplete profile, the site policy, a "login as" bound to a
 * course) or whom the site suspended does not reach a protected route, even
 * with the route's capability: the route does not run and the browser is
 * sent to the step.
 *
 * @internal
 */
#[CoversNothing]
final class MoodleLoginRefusalsTest extends MoodleSiteTestCase
{
    private const string PAGE = '/local/fixtureone/index.php';

    private const string CAPABILITY = 'local/fixtureone:view';

    #[Test]
    public function passwordChangeProfilePolicyAndLoginAsAreFalse(): void
    {
        // The forced password change, read from the user's preferences on each request.
        $user = $this->userWith([self::CAPABILITY]);
        $browser = $this->browserLoggedInAs($user);
        $this->assertOpens($browser);
        set_user_preference('auth_forcepasswordchange', 1, $user);
        $this->assertRefused($browser->get(self::PAGE), '/login/change_password.php');

        // An incomplete profile, as Moodle reads it at login.
        $user = $this->userWith([self::CAPABILITY]);
        $this->setField($user, 'email', '');
        $this->assertRefused($this->browserLoggedInAs($user)->get(self::PAGE), '/user/edit.php');

        // The site policy the user has not agreed to.
        set_config('sitepolicy', 'https://example.com/policy');

        try {
            $user = $this->userWith([self::CAPABILITY]);
            $this->assertRefused($this->browserLoggedInAs($user)->get(self::PAGE), '/user/policy.php');
        } finally {
            set_config('sitepolicy', '');
        }

        // A "login as" bound to a course: Moodle keeps that session in the course.
        $this->assertLoginAsStaysInItsCourse();
    }

    #[Test]
    public function aSuspendedUserHasNoSession(): void
    {
        global $CFG;

        require_once $CFG->dirroot . '/user/lib.php';

        $user = $this->userWith([self::CAPABILITY]);
        $browser = $this->browserLoggedInAs($user);
        $this->assertOpens($browser);

        // Suspended as Moodle's user editing page does it: the flag, then
        // every session of the user ends.
        user_update_user((object) ['id' => $user->id, 'suspended' => 1], false, false);
        manager::destroy_user_sessions((int) $user->id);

        $this->assertRefused($browser->get(self::PAGE), '/login/index.php');
    }

    private function assertLoginAsStaysInItsCourse(): void
    {
        global $CFG;

        require_once $CFG->dirroot . '/course/lib.php';

        require_once $CFG->libdir . '/enrollib.php';

        $course = create_course((object) ['fullname' => 'Integration login as', 'shortname' => 'itla' . bin2hex(random_bytes(4)), 'category' => 1]);

        try {
            $target = $this->userWith([self::CAPABILITY]);
            self::assertTrue(enrol_try_internal_enrol((int) $course->id, (int) $target->id));
            $actor = $this->userWith(['moodle/user:loginas', 'moodle/course:view']);
            $browser = $this->browserLoggedInAs($actor);

            $page = $browser->get('/course/view.php?id=' . $course->id);
            self::assertSame(1, preg_match('/"sesskey":"([^"]+)"/', $page->body, $match), 'no sesskey on the course page: ' . $page->status);

            $loginas = $browser->get(sprintf('/course/loginas.php?id=%d&user=%d&sesskey=%s', $course->id, $target->id, $match[1]));
            self::assertContains($loginas->status, [200, 302, 303], $loginas->body);
            self::assertTrue($this->userWasLoggedInAs((int) $target->id), 'Moodle did not log the actor in as the target');

            $this->assertRefused($browser->get(self::PAGE), '/course/view.php?id=' . $course->id);
        } finally {
            delete_course($course, false);
        }
    }

    private function userWasLoggedInAs(int $userId): bool
    {
        global $DB;

        return $DB->record_exists('logstore_standard_log', ['eventname' => '\core\event\user_loggedinas', 'relateduserid' => $userId]);
    }

    private function assertOpens(SiteBrowser $browser): void
    {
        $answer = $browser->get(self::PAGE);
        self::assertSame(200, $answer->status, $answer->body);
    }

    private function assertRefused(HttpAnswer $answer, string $step): void
    {
        self::assertContains($answer->status, [302, 303], $answer->status . ' ' . substr($answer->body, 0, 600));
        self::assertStringContainsString($step, (string) $answer->header('location'));
        self::assertStringNotContainsString('local_fixtureone', $answer->body);
    }

    private function setField(stdClass $user, string $field, string $value): void
    {
        global $DB;

        $DB->set_field('user', $field, $value, ['id' => $user->id]);
        context_system::instance()->mark_dirty();
    }
}
