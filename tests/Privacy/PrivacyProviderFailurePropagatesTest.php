<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Privacy;

use core_privacy\local\request\approved_contextlist;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Tests\Logging\Fixture\ThrowingLogger;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyComposition;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyLog;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A throw from the repository or from a provider is logged without personal
 * data and rethrown unchanged; the remaining providers do not run.
 *
 * @internal
 */
#[CoversClass(PrivacyProvider::class)]
#[RunTestsInSeparateProcesses]
final class PrivacyProviderFailurePropagatesTest extends KernelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PrivacyComposition::install(ProductAKernel::class, 'local_producta', ['a' => 0, 'b' => 0]);
        RecordingLogger::$records = [];
    }

    #[Test]
    public function aProviderFailureIsRethrownAndStopsTheRest(): void
    {
        PrivacyLog::$failOn = 'a';

        try {
            PrivacyProvider::delete_data_for_user(ProductAKernel::class, new approved_contextlist());
            self::fail('The failure must propagate.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('failure of a', $runtimeException->getMessage());
        }

        self::assertCount(2, PrivacyLog::$calls, 'the repository and the failing provider only');
        self::assertStringStartsWith('a:', PrivacyLog::$calls[1]);
    }

    #[Test]
    public function aRepositoryFailureRunsNoProvider(): void
    {
        PrivacyLog::$failOn = 'repository';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('failure of repository');

        try {
            PrivacyProvider::export_user_data(ProductAKernel::class, new approved_contextlist());
        } finally {
            self::assertCount(1, PrivacyLog::$calls);
        }
    }

    #[Test]
    public function theFailureIsLoggedAtErrorWithoutPersonalData(): void
    {
        PrivacyLog::$failOn = 'b';

        try {
            PrivacyProvider::get_contexts_for_userid(ProductAKernel::class, 424242);
        } catch (RuntimeException) {
        }

        self::assertCount(1, RecordingLogger::$records);
        $record = RecordingLogger::$records[0];

        self::assertSame('error', $record['level']);
        self::assertSame('get_contexts_for_userid', $record['context']['operation']);
        self::assertSame('provider.b', $record['context']['provider']);
        self::assertInstanceOf(RuntimeException::class, $record['context']['exception']);
        self::assertSame(['operation', 'provider', 'exception'], array_keys($record['context']));
        self::assertStringNotContainsString('424242', $record['message'] . json_encode($record['context']['operation'] . $record['context']['provider']));
    }

    #[Test]
    public function aLoggerThatFailsNeverReplacesTheFailure(): void
    {
        PrivacyComposition::install(ProductAKernel::class, 'local_producta', ['a' => 0], static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, ThrowingLogger::class)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        });
        PrivacyLog::$failOn = 'a';

        $this->expectExceptionMessage('failure of a');

        PrivacyProvider::delete_data_for_user(ProductAKernel::class, new approved_contextlist());
    }
}
