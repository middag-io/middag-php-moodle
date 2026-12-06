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

use context;
use core_privacy\local\request\approved_contextlist;
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Tests\Http\Fixture\PreHandleProbe;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyComposition;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyLog;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;

/**
 * The privacy callbacks read no request input; they never call the access gate.
 *
 * @internal
 */
#[CoversClass(PrivacyProvider::class)]
#[RunTestsInSeparateProcesses]
final class PrivacyProviderNotGatedTest extends KernelTestCase
{
    #[Test]
    public function noPrivacyCallbackReachesTheGate(): void
    {
        PreHandleProbe::$events = [];
        PrivacyComposition::install(ProductAKernel::class, 'local_producta', ['a' => 0], EntryComposition::withAccess(...));

        PrivacyProvider::get_contexts_for_userid(ProductAKernel::class, 1);
        PrivacyProvider::export_user_data(ProductAKernel::class, new approved_contextlist());
        PrivacyProvider::delete_data_for_all_users_in_context(ProductAKernel::class, new context());
        PrivacyProvider::delete_data_for_user(ProductAKernel::class, new approved_contextlist());

        self::assertCount(8, PrivacyLog::$calls);
        self::assertSame([], PreHandleProbe::$events, 'the authenticator was never asked');

        $source = (string) file_get_contents((string) (new ReflectionClass(PrivacyProvider::class))->getFileName());
        self::assertStringNotContainsString('decideForAction', $source);
        self::assertStringNotContainsString('AccessGate', $source);
    }
}
