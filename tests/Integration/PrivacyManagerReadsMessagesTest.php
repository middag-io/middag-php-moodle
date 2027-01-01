<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use context_user;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\contextlist_collection;
use core_privacy\manager;
use local_fixtureone\app\Kernel;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Moodle\Tests\Integration\Fixture\FixtureGradeCommand;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use ZipArchive;

/**
 * The privacy tool of Moodle exports and erases the messages of the plugin: of
 * the adhoc queue and of the failure table.
 *
 * @internal
 */
final class PrivacyManagerReadsMessagesTest extends MoodleSiteTestCase
{
    private const string COMPONENT = 'local_fixtureone';

    #[Test]
    public function theStudentHasTheContentAndTheTeacherOnlyWhatStays(): void
    {
        global $DB;

        $student = $this->userWith([]);
        $teacher = $this->userWith([]);
        $message = new Envelope(new FixtureGradeCommand((int) $student->id, 'grade-of-the-student'), [new UserContextStamp((int) $teacher->id)]);
        Kernel::get('messenger.transport.failed')->send($message);
        Kernel::get('messenger.transport.async')->send($message);
        $DB->set_field('task_adhoc', 'attemptsavailable', 0, ['component' => self::COMPONENT]);

        $ofTheTeacher = $this->export($teacher);
        self::assertStringContainsString('stays after a request to delete your data: you only sent it', $ofTheTeacher);
        self::assertStringNotContainsString('grade-of-the-student', $ofTheTeacher);
        self::assertSame(2, substr_count($this->export($student), 'grade-of-the-student'));

        $this->erase($teacher);
        self::assertSame([1, 1], $this->counts());

        $this->erase($student);
        self::assertSame([0, 0], $this->counts());
        $this->erase($student);
    }

    /**
     * @return array{int, int} the failures, and the tasks of the plugin
     */
    private function counts(): array
    {
        global $DB;

        return [$DB->count_records('local_fixtureone_failed'), $DB->count_records('task_adhoc', ['component' => self::COMPONENT])];
    }

    private function export(stdClass $user): string
    {
        $archive = new ZipArchive();
        $path = (new manager())->export_user_data($this->approved($user));
        self::assertTrue($archive->open($path));
        $text = '';

        for ($i = 0; $i < $archive->numFiles; ++$i) {
            if (str_contains((string) $archive->getNameIndex($i), 'middag.messages') && str_ends_with((string) $archive->getNameIndex($i), '.json')) {
                $text .= $archive->getFromIndex($i);
            }
        }

        $archive->close();
        self::assertNotSame('', $text);

        return $text;
    }

    private function erase(stdClass $user): void
    {
        ob_start();
        (new manager())->delete_data_for_user($this->approved($user));
        ob_end_clean();
    }

    private function approved(stdClass $user): contextlist_collection
    {
        $approved = new contextlist_collection((int) $user->id);
        $approved->add_contextlist(new approved_contextlist($user, self::COMPONENT, [context_user::instance((int) $user->id)->id]));

        return $approved;
    }
}
