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
use ReflectionClass;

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
    public function anEmptyTimeArrivesEmptyAndGoesBackEmpty(): void
    {
        foreach ([Grade::class, GradeItem::class] as $entity) {
            $read = $entity::fromRecord(['timecreated' => null, 'timemodified' => null]);

            self::assertNull($read->getTimecreated());
            self::assertNull($read->getTimemodified());
            self::assertNull($read->toRecord()->timemodified, 'saving it does not write a time that was never there');
            self::assertSame(0, (new $entity())->getTimecreated());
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

    /**
     * Who programs reads the types in the `@method` lines.
     */
    #[Test]
    public function theLinesOfEachEntitySayWhatCanArriveEmpty(): void
    {
        $checked = 0;

        foreach (glob(\dirname(__DIR__, 2) . '/src/Domain/*/*.php') ?: [] as $file) {
            $class = 'Middag\Moodle\Domain\\' . basename(\dirname($file)) . '\\' . basename($file, '.php');

            if (!is_subclass_of($class, AbstractMoodleEntity::class)) {
                continue;
            }

            $entity = new ReflectionClass($class);
            preg_match_all('/@method\s+(\S+)\s+get_(\w+)\(/', (string) $entity->getDocComment(), $lines, PREG_SET_ORDER);

            foreach ($lines as [, $type, $property]) {
                self::assertSame($entity->getProperty($property)->getType()?->allowsNull(), str_contains($type, 'null'), $class . ' ' . $property);
                ++$checked;
            }
        }

        self::assertGreaterThan(50, $checked);
    }
}
