<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Domain;

use Middag\Moodle\Domain\AbstractMoodleEntity;
use Middag\Moodle\Domain\Enrolment\Enrol;
use Middag\Moodle\Domain\File\StoredFile;
use Middag\Moodle\Domain\Grade\Grade;
use Middag\Moodle\Domain\Grade\GradeItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A column that Moodle's `install.xml` leaves nullable is read, and arrives
 * empty.
 *
 * @internal
 */
#[CoversClass(AbstractMoodleEntity::class)]
final class EmptyColumnTest extends TestCase
{
    #[Test]
    public function anEmptyTimeIsNoTime(): void
    {
        foreach ([Grade::class, GradeItem::class] as $entity) {
            $read = $entity::fromRecord(['timecreated' => null, 'timemodified' => null]);

            self::assertSame(0, $read->getTimecreated());
            self::assertSame(0, $read->getTimemodified());
        }
    }

    /**
     * @param class-string<AbstractMoodleEntity> $entity
     * @param list<string>                       $columns
     */
    #[Test]
    #[DataProvider('nullableColumns')]
    public function anEmptyColumnArrivesEmpty(string $entity, array $columns): void
    {
        $read = $entity::fromRecord(array_fill_keys($columns, null));

        foreach ($columns as $column) {
            self::assertNull($read->{$column}, $column);
        }
    }

    /**
     * @return iterable<string, array{class-string<AbstractMoodleEntity>, list<string>}>
     */
    public static function nullableColumns(): iterable
    {
        yield 'grade_items' => [GradeItem::class, ['courseid', 'categoryid']];

        yield 'grade_grades' => [Grade::class, ['usermodified']];

        yield 'files' => [StoredFile::class, ['userid', 'mimetype']];

        yield 'enrol' => [Enrol::class, ['enrolperiod', 'enrolstartdate', 'enrolenddate', 'expirynotify', 'expirythreshold', 'notifyall', 'roleid']];
    }
}
