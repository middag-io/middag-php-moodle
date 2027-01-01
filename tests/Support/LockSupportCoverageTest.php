<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Support;

use core\lock\lock;
use Exception;
use LogicException;
use Middag\Moodle\Shared\ValueObject\LockAttempt;
use Middag\Moodle\Support\LockSupport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * LockSupport wraps Moodle's lock_config/lock_factory. The factory and lock are
 * recording doubles (tests/stubs/support/output-db.php) driven by $GLOBALS flags,
 * so acquisition success, unavailability, and failure branches are all reachable.
 *
 * @internal
 */
#[CoversClass(LockSupport::class)]
#[CoversClass(LockAttempt::class)]
final class LockSupportCoverageTest extends TestCase
{
    protected function setUp(): void
    {
        $this->resetLockGlobals();
    }

    protected function tearDown(): void
    {
        $this->resetLockGlobals();
    }

    #[Test]
    public function testExecuteRunsTheCallbackAndReleasesTheLock(): void
    {
        $result = LockSupport::execute('local_example', 'job_42', fn (): string => 'work-done');

        self::assertSame('work-done', $result);
        self::assertTrue($GLOBALS['__middag_test_lock_released'] ?? false);
    }

    #[Test]
    public function testExecuteReturnsNullAndSkipsTheCallbackWhenTheLockIsUnavailable(): void
    {
        $GLOBALS['__middag_test_lock_unavailable'] = true;
        $called = false;

        $result = LockSupport::execute('local_example', 'job_42', function () use (&$called): string {
            $called = true;

            return 'work-done';
        });

        self::assertNull($result);
        self::assertFalse($called);
    }

    #[Test]
    public function testAttemptSaysThatTheWorkRanEvenWhenItReturnedNothing(): void
    {
        $attempt = LockSupport::attempt('local_example', 'job_42', static fn (): null => null);

        self::assertTrue($attempt->ran);
        self::assertNull($attempt->value());
        self::assertTrue($GLOBALS['__middag_test_lock_released'] ?? false);
    }

    #[Test]
    public function testAttemptOnABusyResourceHasNoValueToRead(): void
    {
        $GLOBALS['__middag_test_lock_unavailable'] = true;

        $attempt = LockSupport::attempt('local_example', 'job_42', static fn (): never => self::fail('must not run'));

        self::assertFalse($attempt->ran);
        $this->expectException(LogicException::class);
        $attempt->value();
    }

    #[Test]
    public function testAttemptNeverReadsAFailureAsBusy(): void
    {
        try {
            LockSupport::attempt('local_example', 'job_42', static fn (): never => throw new RuntimeException('work'));
            self::fail('The error of the work reaches the caller.');
        } catch (RuntimeException $exception) {
            self::assertSame('work', $exception->getMessage());
            self::assertTrue($GLOBALS['__middag_test_lock_released'] ?? false);
        }

        $GLOBALS['__middag_test_lock_get_throws'] = true;
        $this->expectExceptionMessage('get_lock failed');
        LockSupport::attempt('local_example', 'job_42', static fn (): null => null);
    }

    #[Test]
    public function testExecuteReleasesTheLockEvenWhenTheCallbackThrows(): void
    {
        try {
            LockSupport::execute('local_example', 'job_42', function (): never {
                throw new RuntimeException('boom');
            });
            self::fail('the callback exception should propagate');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('boom', $runtimeException->getMessage());
        }

        self::assertTrue($GLOBALS['__middag_test_lock_released'] ?? false);
    }

    #[Test]
    public function testAcquireReturnsALockHandle(): void
    {
        self::assertInstanceOf(lock::class, LockSupport::acquire('local_example', 'job_42'));
    }

    #[Test]
    public function testAcquireReturnsNullWhenTheLockIsUnavailable(): void
    {
        $GLOBALS['__middag_test_lock_unavailable'] = true;

        self::assertNull(LockSupport::acquire('local_example', 'job_42'));
    }

    #[Test]
    public function testAcquireForwardsTheSafeDefaultMaxlifetime(): void
    {
        // Default 86400 (24h) errs safe on db_record_lock_factory, where a
        // too-small lifetime lets a long job's lock expire mid-run.
        LockSupport::acquire('local_example', 'job_42');

        self::assertSame(86400, $GLOBALS['__middag_test_lock_maxlifetime']);
    }

    #[Test]
    public function testAcquirePropagatesWhenTheLockFactoryIsMisconfigured(): void
    {
        // A failing get_lock_factory() is misconfiguration (e.g. a bad
        // $CFG->lock_factory), not lock contention — it must fail loud instead
        // of being swallowed into the same null as an unavailable lock.
        $GLOBALS['__middag_test_lock_factory_throws'] = true;

        $this->expectException(Exception::class);
        LockSupport::acquire('local_example', 'job_42');
    }

    #[Test]
    public function testAcquireReturnsNullWhenLockAcquisitionThrows(): void
    {
        $GLOBALS['__middag_test_lock_get_throws'] = true;

        self::assertNull(LockSupport::acquire('local_example', 'job_42'));
    }

    #[Test]
    public function testReleaseReleasesTheLock(): void
    {
        $lock = new lock('job_42');

        LockSupport::release($lock);

        self::assertTrue($lock->released);
    }

    #[Test]
    public function testReleaseSwallowsExceptionsFromTheLock(): void
    {
        $GLOBALS['__middag_test_lock_release_throws'] = true;
        $lock = new lock('job_42');

        LockSupport::release($lock);

        // release() threw before marking the lock released; LockSupport traced and
        // swallowed the throwable rather than letting it escape.
        self::assertFalse($lock->released);
    }

    private function resetLockGlobals(): void
    {
        foreach ([
            '__middag_test_lock_released',
            '__middag_test_lock_unavailable',
            '__middag_test_lock_factory_throws',
            '__middag_test_lock_get_throws',
            '__middag_test_lock_release_throws',
            '__middag_test_lock_maxlifetime',
        ] as $key) {
            unset($GLOBALS[$key]);
        }
    }
}
