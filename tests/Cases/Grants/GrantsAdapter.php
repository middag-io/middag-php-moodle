<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Grants;

use core\context\course;
use core\context\system;
use core_course_category;
use core_user;
use Middag\Moodle\Domain\Enrolment\EnrolmentService;

/** The place of the case is a course of Moodle, a role is one of Moodle, and to give it is to enrol the person. */
final class GrantsAdapter
{
    private const array CAPABILITIES = ['doc.read' => 'local/cases:contractread', 'doc.write' => 'local/cases:contractwrite'];

    private const string PASSWORD = 'Case-Person-1';

    /** @var array<string, int> */
    private array $people = [];

    private readonly int $course;

    /** @var array<string, int> */
    private array $roles = [];

    /** The second of the case, and the one of the clock when it was said. */
    private int $now = 0;

    private int $since;

    /** @param array<string, mixed> $suite */
    public function __construct(array $suite)
    {
        global $CFG;

        require_once $CFG->dirroot . '/user/lib.php';

        require_once $CFG->dirroot . '/course/lib.php';
        $this->since = time();
        $this->course = (int) create_course((object) ['fullname' => 'Cases', 'shortname' => 'cases-' . bin2hex(random_bytes(3)), 'category' => core_course_category::get_default()->id])->id;
        $this->role('author', $suite['world']['roles']['author']['permissions']);

        foreach ($suite['world']['given'] as $given) {
            if (isset($this->roles[$given['role']])) {
                $this->give(['at' => 0, 'to' => $given['person'], 'role' => $given['role']]);
            }
        }
    }

    public function remove(): void
    {
        delete_course($this->course, false);
        array_map(delete_role(...), $this->roles);
        array_map(static fn (int $person): bool => delete_user(core_user::get_user($person)), $this->people);
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function give(array $step): array
    {
        $this->pass($step['at']);
        $until = isset($step['until']) ? time() + $step['until'] - $step['at'] : null;

        return ['done' => (new EnrolmentService())->enrol($this->person($step['to']), $this->course, $this->roles[$step['role']], $until)];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function may(array $step): array
    {
        $this->pass($step['at']);
        $place = course::instance($this->course);
        accesslib_clear_all_caches(true);

        // As a page of a course asks: the enrolment that holds now, and the permission in it.
        return ['may' => is_enrolled($place, $this->person($step['person']), self::CAPABILITIES[$step['permission']], true)];
    }

    /** @param list<string> $permissions */
    private function role(string $name, array $permissions): void
    {
        $this->roles[$name] = create_role("cases_{$name}", "cases_{$name}", '');
        set_role_contextlevels($this->roles[$name], [CONTEXT_COURSE]);

        foreach ($permissions as $permission) {
            assign_capability(self::CAPABILITIES[$permission], CAP_ALLOW, $this->roles[$name], system::instance());
        }
    }

    private function person(string $name): int
    {
        global $CFG;

        return $this->people[$name] ??= user_create_user((object) ['username' => 'cases-' . str_replace('_', '-', $name) . '-' . bin2hex(random_bytes(3)), 'password' => self::PASSWORD, 'firstname' => $name, 'lastname' => 'Case', 'email' => bin2hex(random_bytes(4)) . '@school.example', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id], true, false);
    }

    /** The last day is in a row, and the clock of this process does not move. */
    private function pass(int $at): void
    {
        global $DB;

        // The seconds that the case itself takes are not of its time.
        $seconds = $at - $this->now - (time() - $this->since);
        [$this->now, $this->since] = [$at, time()];

        $DB->execute('UPDATE {user_enrolments} SET timestart = timestart - :one, timeend = CASE WHEN timeend = 0 THEN 0 ELSE timeend - :two END WHERE enrolid IN (SELECT id FROM {enrol} WHERE courseid = :course)', ['one' => $seconds, 'two' => $seconds, 'course' => $this->course]);
    }
}
