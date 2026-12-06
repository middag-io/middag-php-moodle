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
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyComposition;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyLog;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

/**
 * With two products in one process each provider answers from its own
 * container; a boot that fails is rethrown.
 *
 * @internal
 */
#[CoversClass(PrivacyProvider::class)]
#[RunTestsInSeparateProcesses]
final class PrivacyProviderTwoProductsTest extends KernelTestCase
{
    #[Test]
    public function eachProviderReadsItsOwnContainer(): void
    {
        PrivacyComposition::install(ProductAKernel::class, 'local_producta', ['only_a' => 0]);
        $logAfterA = null;
        PrivacyComposition::install(ProductBKernel::class, 'local_productb', ['only_b' => 0]);

        PrivacyProvider::get_contexts_for_userid(ProductAKernel::class, 1);
        $logAfterA = PrivacyLog::$calls;
        PrivacyLog::$calls = [];
        PrivacyProvider::get_contexts_for_userid(ProductBKernel::class, 2);

        self::assertSame(['repository:add:1', 'only_a:add:1'], $logAfterA);
        self::assertSame(['repository:add:2', 'only_b:add:2'], PrivacyLog::$calls);
        self::assertNotSame(ProductAKernel::container(), ProductBKernel::container());
    }

    #[Test]
    public function aBootFailureIsRethrown(): void
    {
        FixtureComposition::$builders[ProductAKernel::class] = static fn (): never => throw new RuntimeException('broken');

        $this->expectException(KernelBootException::class);

        PrivacyProvider::delete_data_for_user(ProductAKernel::class, new approved_contextlist());
    }
}
