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
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyComposition;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyLog;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

/**
 * A repeated `delete_data_for_user` after a partial run finishes the job and
 * does not fail for data that is already gone.
 *
 * @internal
 */
#[CoversClass(PrivacyProvider::class)]
#[RunTestsInSeparateProcesses]
final class PrivacyProviderIdempotentDeleteTest extends KernelTestCase
{
    #[Test]
    public function aRepeatAfterAPartialRunFinishes(): void
    {
        PrivacyComposition::install(PluginAKernel::class, 'local_plugina', ['a' => 0, 'b' => 0]);
        PrivacyLog::$store = ['repository' => true, 'a' => true, 'b' => true];
        PrivacyLog::$failOn = 'a';

        try {
            PrivacyProvider::delete_data_for_user(PluginAKernel::class, new approved_contextlist());
            self::fail('The first run must fail half way.');
        } catch (RuntimeException) {
        }

        self::assertSame([], PrivacyLog::$store, 'b was reached after the failure of a');

        // What a did not erase before it failed.
        PrivacyLog::$store = ['a' => true];
        PrivacyLog::$failOn = null;
        PrivacyProvider::delete_data_for_user(PluginAKernel::class, new approved_contextlist());

        self::assertSame([], PrivacyLog::$store);

        // A third run over data that is already gone does not fail either.
        PrivacyProvider::delete_data_for_user(PluginAKernel::class, new approved_contextlist());
        self::assertSame([], PrivacyLog::$store);
    }
}
