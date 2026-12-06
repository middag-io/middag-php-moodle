<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime;

use Middag\Framework\Kernel\Version\LibraryVersionMismatch;
use Middag\Moodle\Runtime\MoodleLibraryVersionNotice;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The notice stores each result under its fingerprint in the product's
 * application cache, answers true only for a new fingerprint and never throws.
 *
 * @internal
 */
#[CoversClass(MoodleLibraryVersionNotice::class)]
final class MoodleLibraryVersionNoticeTest extends TestCase
{
    private const array FLAGS = ['__middag_test_cache_store', '__middag_test_cache_make_throws', '__middag_test_cache_set_throws', '__middag_test_lock_unavailable', '__middag_test_cache_params', '__middag_test_lock_released'];

    protected function setUp(): void
    {
        $this->clear();
        RecordingLogger::$records = [];
    }

    protected function tearDown(): void
    {
        $this->clear();
        RecordingLogger::$records = [];
    }

    #[Test]
    public function theNoticeIsPersistedOnce(): void
    {
        $notice = $this->notice();

        self::assertTrue($notice->notify($this->mismatch('acme/lower')));
        self::assertFalse($notice->notify($this->mismatch('acme/lower')));

        self::assertSame([1, 'local_example', MoodleLibraryVersionNotice::AREA], $GLOBALS['__middag_test_cache_params']);
        self::assertCount(1, $notice->stored());
        self::assertTrue($GLOBALS['__middag_test_lock_released'] ?? false, 'The lock is released.');

        $record = array_values($notice->stored())[0];
        self::assertSame('middag-io/framework', $record['package']);
        self::assertNotContains('/srv/site/local/other/vendor', $record, 'No directory is stored.');
    }

    #[Test]
    public function aStandingMismatchIsLoggedOncePerSite(): void
    {
        self::assertTrue($this->notice()->notify($this->mismatch('acme/lower')));

        // Another request of the site: a new notice over the same cache.
        self::assertFalse($this->notice()->notify($this->mismatch('acme/lower')));
    }

    #[Test]
    public function theLoadOrderDoesNotRewriteTheRecord(): void
    {
        $this->notice()->notify($this->mismatch('acme/first'));
        $this->notice()->notify($this->mismatch('acme/second'));

        $records = $this->notice()->stored();
        self::assertCount(1, $records);
        self::assertSame('acme/first', array_values($records)[0]['lower_product']);
    }

    #[Test]
    public function theNoticeNeverThrows(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;
        self::assertTrue($this->notice()->notify($this->mismatch('acme/lower')));

        unset($GLOBALS['__middag_test_cache_make_throws']);
        $GLOBALS['__middag_test_lock_unavailable'] = true;
        self::assertTrue($this->notice()->notify($this->mismatch('acme/lower')));

        unset($GLOBALS['__middag_test_lock_unavailable']);
        $GLOBALS['__middag_test_cache_set_throws'] = true;
        self::assertTrue($this->notice()->notify($this->mismatch('acme/lower')));
    }

    #[Test]
    public function aStoreFailureLogsOncePerProcess(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;
        $notice = $this->notice();

        self::assertTrue($notice->notify($this->mismatch('acme/lower')));
        self::assertFalse($notice->notify($this->mismatch('acme/lower')), 'A fingerprint answers true once per process.');
        self::assertTrue($notice->notify(LibraryVersionMismatch::unverifiable('local_example', 'unreadable')));

        self::assertCount(1, RecordingLogger::$records);
        self::assertSame('warning', RecordingLogger::$records[0]['level']);
    }

    #[Test]
    public function theNoticeNeverWritesToCoreNotification(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Runtime/MoodleLibraryVersionNotice.php');

        self::assertStringNotContainsString('core\notification', $source);
        self::assertStringNotContainsString('\notification::', $source);
    }

    private function notice(): MoodleLibraryVersionNotice
    {
        return new MoodleLibraryVersionNotice('local_example', new RecordingLogger());
    }

    private function mismatch(string $lower): LibraryVersionMismatch
    {
        return LibraryVersionMismatch::mismatch('local_example', 'middag-io/framework', 'v2.0.0-rc.10', 'v2.0.0-rc.9', $lower, '/srv/site/local/other/vendor');
    }

    private function clear(): void
    {
        foreach (self::FLAGS as $flag) {
            unset($GLOBALS[$flag]);
        }
    }
}
