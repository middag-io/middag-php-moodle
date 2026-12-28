<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Database;

use dml_write_exception;
use Middag\Framework\Exception\MiddagDuplicateRecordException;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
final class MoodleConnectionDuplicateKeyTest extends TestCase
{
    #[Test]
    #[DataProvider('serverTexts')]
    public function aRepeatedKeyIsToldApart(string $text, bool $repeated): void
    {
        $failure = new dml_write_exception('dmlwriteexception');
        $failure->error = $text;
        $db = $this->createMock(moodle_database::class);
        $db->method('insert_record')->willThrowException($failure);

        try {
            (new MoodleConnectionAdapter($db, 'local_test'))->insert('item', ['id' => 4242]);
            self::fail('The write was accepted.');
        } catch (MiddagPersistenceException $exception) {
            self::assertSame($repeated, $exception instanceof MiddagDuplicateRecordException);
            self::assertSame($failure, $exception->getPrevious());
            self::assertStringNotContainsString('4242', $exception->getMessage());
        }
    }

    /** @return iterable<string, array{string, bool}> */
    public static function serverTexts(): iterable
    {
        yield 'mysql' => ["Duplicate entry '4242' for key 'PRIMARY'", true];

        yield 'postgres' => ['ERROR:  duplicate key value violates unique constraint "x_pkey"', true];

        yield 'sql server' => ["Violation of PRIMARY KEY constraint 'x'. Cannot insert duplicate key in object 'dbo.x'.", true];

        yield 'another failure' => ["Unknown column 'x' in 'field list'", false];
    }
}
