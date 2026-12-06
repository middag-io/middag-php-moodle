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

use core_privacy\local\metadata\collection;
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;

/**
 * The delegate builds no kernel and takes the product's `Kernel` class as its
 * first argument.
 *
 * @internal
 */
#[CoversClass(PrivacyProvider::class)]
#[RunTestsInSeparateProcesses]
final class PrivacyProviderNeedsBootTest extends KernelTestCase
{
    #[Test]
    public function theDelegateBuildsNoKernel(): void
    {
        PrivacyComposition::install(ProductAKernel::class, 'local_producta');

        PrivacyProvider::metadata(new collection('local_producta'), []);

        self::assertSame([], FixtureComposition::$builds, 'metadata() boots nothing');

        $source = (string) file_get_contents((string) (new ReflectionClass(PrivacyProvider::class))->getFileName());
        self::assertDoesNotMatchRegularExpression('/::init\(|resetAll|builder\(\)|new [A-Za-z]*Kernel/', $source);
    }

    #[Test]
    public function theKernelClassIsTheFirstArgument(): void
    {
        PrivacyComposition::install(ProductAKernel::class, 'local_producta');

        PrivacyProvider::get_contexts_for_userid(ProductAKernel::class, 3);

        self::assertSame([ProductAKernel::class => 1], FixtureComposition::$builds, 'only the named product boots');
        self::assertArrayNotHasKey(ProductBKernel::class, FixtureComposition::$builds);
    }
}
