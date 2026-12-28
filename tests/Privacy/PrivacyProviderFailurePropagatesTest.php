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

use Closure;
use context;
use core_privacy\local\request\approved_contextlist;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Tests\Logging\ErrorLogCapture;
use Middag\Moodle\Tests\Logging\Fixture\ThrowingLogger;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyComposition;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyLog;
use Middag\Moodle\Tests\Privacy\Fixture\SpyPlace;
use Middag\Moodle\Tests\Privacy\Fixture\SpyProvider;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Throwable;

/**
 * A throw from the repository or from a provider is logged without personal
 * data and thrown again unchanged, after the others and the places were asked.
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
        PrivacyComposition::install(PluginAKernel::class, 'local_plugina', ['a' => 0, 'b' => 0]);
        RecordingLogger::$records = [];
    }

    /**
     * @param list<string> $asked who is asked, in order
     */
    #[Test]
    #[TestWith(['a', ['repository', 'a', 'b', 'place']])]
    #[TestWith(['b', ['repository', 'a', 'b', 'place']])]
    #[TestWith(['repository', ['repository', 'a', 'b', 'place']])]
    public function aFailureIsThrownAgainAfterEveryoneWasAsked(string $failing, array $asked): void
    {
        $this->installWithAPlace();
        PrivacyLog::$failOn = $failing;

        try {
            PrivacyProvider::delete_data_for_all_users_in_context(PluginAKernel::class, $this->userContext());
            self::fail('The failure must propagate.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('failure of ' . $failing, $runtimeException->getMessage());
        }

        self::assertSame($asked, [...array_map(static fn (string $call): string => explode(':', $call)[0], PrivacyLog::$calls), ...(SpyPlace::$erased === [] ? [] : ['place'])]);
    }

    #[Test]
    public function aProviderThatCannotBeBuiltDoesNotHideTheOthers(): void
    {
        $this->installWithAPlace(static function (ContainerBuilder $builder): void {
            $builder->register('provider.broken', SpyProvider::class)
                ->setFactory([self::class, 'broken'])
                ->addTag(PrivacyProvider::PROVIDER_TAG, ['priority' => 10]);
            $builder->register('provider.other', stdClass::class)->addTag(PrivacyProvider::PROVIDER_TAG, ['priority' => 5]);
        });

        try {
            PrivacyProvider::delete_data_for_all_users_in_context(PluginAKernel::class, $this->userContext());
            self::fail('The failure must propagate.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('cannot be built', $runtimeException->getMessage());
        }

        self::assertCount(3, PrivacyLog::$calls);
        self::assertNotSame([], SpyPlace::$erased);
        self::assertSame(['provider.broken', 'provider.other'], array_column(array_column(RecordingLogger::$records, 'context'), 'provider'), 'each failure has its line');
    }

    public static function broken(): never
    {
        throw new RuntimeException('cannot be built');
    }

    #[Test]
    public function theFailureIsLoggedAtErrorWithoutPersonalData(): void
    {
        PrivacyLog::$failOn = 'b';

        try {
            PrivacyProvider::get_contexts_for_userid(PluginAKernel::class, 424242);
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
        PrivacyComposition::install(PluginAKernel::class, 'local_plugina', ['a' => 0], static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, ThrowingLogger::class)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        });
        PrivacyLog::$failOn = 'a';

        $failure = null;
        $logged = ErrorLogCapture::during(static function () use (&$failure): void {
            try {
                PrivacyProvider::delete_data_for_user(PluginAKernel::class, new approved_contextlist());
            } catch (Throwable $throwable) {
                $failure = $throwable;
            }
        });

        self::assertStringContainsString('failure of a', (string) $failure?->getMessage());
        self::assertStringContainsString('A line of level "error" was not written', $logged);
    }

    /**
     * @param null|Closure(ContainerBuilder): void $extra
     */
    private function installWithAPlace(?Closure $extra = null): void
    {
        SpyPlace::$erased = [];
        PrivacyComposition::install(PluginAKernel::class, 'local_plugina', ['a' => 0, 'b' => 0], static function (ContainerBuilder $builder) use ($extra): void {
            $builder->register(SpyPlace::class, SpyPlace::class)->setAutoconfigured(true);
            $extra?->__invoke($builder);
        });
    }

    private function userContext(): context
    {
        $context = new context(7);
        $context->contextlevel = CONTEXT_USER;
        $context->instanceid = 7;

        return $context;
    }
}
