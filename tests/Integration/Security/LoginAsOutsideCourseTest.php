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

use context_course;
use context_system;
use Middag\Moodle\Tests\Integration\Fixture\HttpAnswer;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\SiteBrowser;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use stdClass;

/**
 * A "login as" session over HTTP. One bound to a course reaches no framework
 * route of a product, even when the user it acts as holds the route's
 * capability: the page is sent to the course and an AJAX request is a 401.
 * A "login as" at system context reaches the route as before.
 *
 * @internal
 */
#[CoversNothing]
final class LoginAsOutsideCourseTest extends MoodleSiteTestCase
{
    private const string PAGE = '/local/fixtureone/index.php';

    private const string AJAX = '/local/fixtureone/index.php/api/hello';

    private const string CAPABILITY = 'local/fixtureone:view';

    /** @var list<int> */
    private array $courseRoles = [];

    protected function tearDown(): void
    {
        foreach ($this->courseRoles as $role) {
            delete_role($role);
        }

        $this->courseRoles = [];
        parent::tearDown();
    }

    #[Test]
    public function aCourseBoundLoginAsIsRefusedOnASystemRoute(): void
    {
        global $CFG;

        require_once $CFG->dirroot . '/course/lib.php';

        require_once $CFG->libdir . '/enrollib.php';

        $course = create_course((object) ['fullname' => 'Integration login as', 'shortname' => 'itla' . bin2hex(random_bytes(4)), 'category' => 1]);

        try {
            $target = $this->userWith([self::CAPABILITY]);
            self::assertTrue(enrol_try_internal_enrol((int) $course->id, (int) $target->id));

            // The actor may log in as others only inside the course.
            $actor = $this->userWith([]);
            $this->grantInCourse($actor, (int) $course->id, ['moodle/user:loginas', 'moodle/course:view']);
            $browser = $this->browserForUser($actor);

            $this->loginAs($browser, (int) $course->id, (int) $target->id);
            self::assertSame(
                (int) context_course::instance((int) $course->id)->id,
                $this->loginAsContextId((int) $target->id),
                'Moodle did not bind the "login as" to the course',
            );

            $answer = $browser->get(self::PAGE);
            $this->report('GET ' . self::PAGE, $answer);

            self::assertContains($answer->status, [302, 303], $answer->status . ' ' . substr($answer->body, 0, 600));
            self::assertStringContainsString('/course/view.php?id=' . $course->id, (string) $answer->header('location'));
            self::assertStringNotContainsString('local_fixtureone', $answer->body);

            $ajax = $browser->get(self::AJAX, ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
            $this->report('GET ' . self::AJAX . ' (AJAX)', $ajax);

            self::assertSame(401, $ajax->status, substr($ajax->body, 0, 600));
            self::assertStringNotContainsString(':hello', $ajax->body);
        } finally {
            delete_course($course, false);
        }
    }

    #[Test]
    public function aCourseBoundLoginAsIsRefusedOnThePluginfileCallback(): void
    {
        global $CFG;

        require_once $CFG->dirroot . '/course/lib.php';

        require_once $CFG->libdir . '/enrollib.php';

        // The fixture's pluginfile callback asks the gate (decideForAction).
        $content = 'login-as file ' . bin2hex(random_bytes(4));
        $file = get_file_storage()->create_file_from_string([
            'contextid' => context_system::instance()->id, 'component' => 'local_fixtureone', 'filearea' => 'docs',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'la-' . bin2hex(random_bytes(4)) . '.txt',
        ], $content);
        $url = '/pluginfile.php/' . context_system::instance()->id . '/local_fixtureone/docs/0/' . rawurlencode($file->get_filename());
        $course = create_course((object) ['fullname' => 'Integration login as file', 'shortname' => 'itlf' . bin2hex(random_bytes(4)), 'category' => 1]);

        try {
            $target = $this->userWith([self::CAPABILITY]);
            self::assertTrue(enrol_try_internal_enrol((int) $course->id, (int) $target->id));
            self::assertSame($content, $this->browserForUser($target)->get($url)->body, 'the target itself reads the file');

            $actor = $this->userWith([]);
            $this->grantInCourse($actor, (int) $course->id, ['moodle/user:loginas', 'moodle/course:view']);
            $browser = $this->browserForUser($actor);
            $this->loginAs($browser, (int) $course->id, (int) $target->id);
            self::assertSame(
                (int) context_course::instance((int) $course->id)->id,
                $this->loginAsContextId((int) $target->id),
                'Moodle did not bind the "login as" to the course',
            );

            $answer = $browser->get($url);
            $this->report('GET pluginfile', $answer);
            self::assertNotSame(200, $answer->status);
            self::assertStringNotContainsString($content, $answer->body);
        } finally {
            delete_course($course, false);
            $file->delete();
        }
    }

    #[Test]
    public function aSiteLevelLoginAsReachesTheSystemRoute(): void
    {
        $target = $this->userWith([self::CAPABILITY]);
        $browser = $this->browserAs(['moodle/user:loginas']);

        $this->loginAs($browser, (int) SITEID, (int) $target->id);
        self::assertSame((int) context_system::instance()->id, $this->loginAsContextId((int) $target->id), 'Moodle did not log in as the target at system context');

        $answer = $browser->get(self::PAGE);

        self::assertSame(200, $answer->status, $answer->body);
        self::assertSame('local_fixtureone', $answer->body);
    }

    /**
     * Moodle's own "login as" page, with the actor's sesskey.
     */
    private function loginAs(SiteBrowser $browser, int $courseId, int $userId): void
    {
        $page = $browser->get($courseId === (int) SITEID ? '/user/profile.php' : '/course/view.php?id=' . $courseId);
        self::assertSame(1, preg_match('/"sesskey":"([^"]+)"/', $page->body, $match), 'no sesskey on the page: ' . $page->status);

        $answer = $browser->get(sprintf('/course/loginas.php?id=%d&user=%d&sesskey=%s', $courseId, $userId, $match[1]));
        self::assertContains($answer->status, [200, 302, 303], substr($answer->body, 0, 600));
    }

    /**
     * The context of the last "login as" Moodle logged for `$userId`.
     */
    private function loginAsContextId(int $userId): int
    {
        global $DB;

        $events = $DB->get_records('logstore_standard_log', ['eventname' => '\core\event\user_loggedinas', 'relateduserid' => $userId], 'id DESC', 'id, contextid', 0, 1);
        self::assertNotSame([], $events, 'Moodle logged no "login as" for the target');

        return (int) reset($events)->contextid;
    }

    /**
     * A role at course level with `$capabilities`, given to `$user` in the course.
     *
     * @param list<string> $capabilities
     */
    private function grantInCourse(stdClass $user, int $courseId, array $capabilities): void
    {
        $suffix = bin2hex(random_bytes(4));
        $role = create_role('Integration course ' . $suffix, 'itc' . $suffix, '');
        $this->courseRoles[] = $role;
        set_role_contextlevels($role, [CONTEXT_COURSE]);
        $system = context_system::instance();

        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $system->id, true);
        }

        $context = context_course::instance($courseId);
        role_assign($role, (int) $user->id, $context->id);
        $context->mark_dirty();
    }

    /**
     * The raw answer, for the record of the run.
     */
    private function report(string $request, HttpAnswer $answer): void
    {
        $headers = array_intersect_key($answer->headers, array_flip(['location', 'content-type', 'cache-control', 'x-inertia-location', 'www-authenticate']));
        ksort($headers);
        $lines = [$request, 'HTTP ' . $answer->status];

        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        fwrite(STDERR, "\n[login-as outside its course]\n" . implode("\n", $lines) . "\n");
    }
}
