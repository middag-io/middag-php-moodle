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

use dml_exception;
use Middag\Framework\Exception\MiddagDuplicateRecordException;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\Internal\DatabaseRefusal;
use moodle_transaction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * @internal
 */
#[CoversClass(DatabaseRefusal::class)]
final class DatabaseRefusalTest extends TestCase
{
    #[Test]
    public function aCommitThatWorksSaysNothingAndARefusedOneIsOurs(): void
    {
        DatabaseRefusal::commit($this->createStub(moodle_transaction::class));

        $refused = new dml_exception('dmlwriteexception');
        $transaction = $this->createMock(moodle_transaction::class);
        $transaction->method('allow_commit')->willThrowException($refused);

        try {
            DatabaseRefusal::commit($transaction);
            self::fail('The refusal was lost.');
        } catch (MiddagPersistenceException $exception) {
            self::assertSame(['The database refused the commit.', $refused], [$exception->getMessage(), $exception->getPrevious()]);
        }
    }

    #[Test]
    public function aRepeatedKeyHasItsOwnTypeAndNoTextOfTheDatabase(): void
    {
        $refused = new class('dmlwriteexception') extends dml_exception {
            public $error = "Duplicate entry 'ana@example.org' for key 'email'";
        };

        try {
            DatabaseRefusal::translated(static fn (): never => throw $refused);
        } catch (Throwable $throwable) {
            self::assertInstanceOf(MiddagDuplicateRecordException::class, $throwable);
            self::assertStringNotContainsString('ana', $throwable->getMessage());
        }

        self::assertSame(3, DatabaseRefusal::translated(static fn (): int => 3));
    }

    #[Test]
    public function whatIsNotOfTheDatabasePassesAsItIs(): void
    {
        $this->expectExceptionObject(new RuntimeException('of the work'));

        DatabaseRefusal::translated(static fn (): never => throw new RuntimeException('of the work'));
    }
}
