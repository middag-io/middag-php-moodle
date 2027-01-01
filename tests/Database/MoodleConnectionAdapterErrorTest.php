<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Database;

use dml_write_exception;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * DB-09: the error of the database does not reach whoever called.
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
final class MoodleConnectionAdapterErrorTest extends TestCase
{
    /**
     * @param list<mixed> $arguments
     */
    #[Test]
    #[DataProvider('calls')]
    public function theErrorIsOursAndHasNoTextOfTheDatabase(string $moodle, string $method, array $arguments): void
    {
        $native = new dml_write_exception('Duplicate entry ana@example.org');
        $db = $this->createMock(moodle_database::class);
        $db->method($moodle)->willThrowException($native);

        try {
            (new MoodleConnectionAdapter($db, 'local_example', null, []))->{$method}(...$arguments);
            self::fail('No exception.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            self::assertStringNotContainsString('ana@example.org', $middagPersistenceException->getMessage());
            self::assertSame($native, $middagPersistenceException->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{string, string, list<mixed>}>
     */
    public static function calls(): iterable
    {
        yield 'insert' => ['insert_record', 'insert', ['invoice', ['state' => 'open']]];

        yield 'update' => ['update_record', 'update', ['invoice', ['id' => 1]]];

        yield 'delete' => ['delete_records', 'delete', ['invoice', ['id' => 1]]];

        yield 'fetch' => ['get_record_sql', 'fetch', ['SELECT 1']];

        yield 'fetchAll' => ['get_recordset_sql', 'fetchAll', ['SELECT 1']];

        yield 'find' => ['get_record', 'find', ['invoice', ['id' => 1]]];

        yield 'findAll' => ['get_records', 'findAll', ['invoice']];
    }
}
