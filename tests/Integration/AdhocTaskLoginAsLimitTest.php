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

use context_course;
use local_fixtureone\app\Kernel as FixtureOne;
use Middag\Framework\Bus\Context\Impersonation;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommand;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommandHandler;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The work of somebody who acts as another person keeps the limit of that
 * entry through the queue: what the other person may do in course B is refused
 * when the entry was for course A (MDL-027, item 5b).
 *
 * @internal
 */
final class AdhocTaskLoginAsLimitTest extends MoodleSiteTestCase
{
    /** @var list<int> */
    private array $courses = [];

    protected function tearDown(): void
    {
        foreach ($this->courses as $course) {
            delete_course($course, false);
        }

        $this->courses = [];

        parent::tearDown();
    }

    #[Test]
    public function aCourseTheEntryWasNotForIsRefusedInTheQueue(): void
    {
        [$actor, $user, $inside, $outside] = $this->teacherOfTwoCourses();

        // The control: as that person, with no entry, both courses are theirs.
        self::assertSame(
            ['actor' => 0, 'course_' . $inside => true, 'course_' . $outside => true],
            $this->runThroughTheQueue(new UserContextStamp($user), [$inside, $outside]),
        );

        self::assertSame(
            ['actor' => $actor, 'course_' . $inside => true, 'course_' . $outside => false],
            $this->runThroughTheQueue(
                new UserContextStamp($user, new Impersonation($actor, ['context' => context_course::instance($inside)->id])),
                [$inside, $outside],
            ),
        );
    }

    /**
     * @return array{int, int, int, int} who acts, the other person and their two courses
     */
    private function teacherOfTwoCourses(): array
    {
        global $CFG, $DB;

        require_once $CFG->dirroot . '/course/lib.php';

        $actor = (int) $this->userWith([])->id;
        $user = (int) $this->userWith([])->id;
        $teacher = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);

        foreach (['A', 'B'] as $name) {
            $short = 'limit' . $name . bin2hex(random_bytes(4));
            $course = create_course((object) ['fullname' => $short, 'shortname' => $short, 'category' => 1]);
            $this->courses[] = (int) $course->id;
            role_assign($teacher, $user, context_course::instance($course->id)->id);
        }

        return [$actor, $user, ...$this->courses];
    }

    /**
     * @param list<int> $courses
     *
     * @return array<string, mixed> what the handler saw when cron ran it
     */
    private function runThroughTheQueue(UserContextStamp $stamp, array $courses): array
    {
        global $DB;

        $marker = 'courses' . bin2hex(random_bytes(4));
        set_config('ask_' . $marker, json_encode($courses, JSON_THROW_ON_ERROR), 'local_fixtureone');
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $bus->dispatch(new FixtureCommand($marker), [$stamp]);
        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker), 'the work did not wait for the queue');
        $cron = self::runCron();

        $seen = $DB->get_field('config_plugins', 'value', ['plugin' => 'local_fixtureone', 'name' => 'seen_' . $marker]);

        foreach (['ask_', 'seen_', 'run_'] as $name) {
            unset_config($name . $marker, 'local_fixtureone');
        }

        self::assertIsString($seen, $cron);

        return json_decode($seen, true, flags: JSON_THROW_ON_ERROR);
    }
}
