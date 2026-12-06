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
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;

/**
 * The delegate builds no kernel and takes the plugin's `Kernel` class as its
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
        PrivacyComposition::install(PluginAKernel::class, 'local_plugina');

        PrivacyProvider::metadata(new collection('local_plugina'), []);

        self::assertSame([], FixtureComposition::$builds, 'metadata() boots nothing');

        $source = (string) file_get_contents((string) (new ReflectionClass(PrivacyProvider::class))->getFileName());
        self::assertDoesNotMatchRegularExpression('/::init\(|resetAll|builder\(\)|new [A-Za-z]*Kernel/', $source);
    }

    #[Test]
    public function theKernelClassIsTheFirstArgument(): void
    {
        PrivacyComposition::install(PluginAKernel::class, 'local_plugina');

        PrivacyProvider::get_contexts_for_userid(PluginAKernel::class, 3);

        self::assertSame([PluginAKernel::class => 1], FixtureComposition::$builds, 'only the named plugin boots');
        self::assertArrayNotHasKey(PluginBKernel::class, FixtureComposition::$builds);
    }
}
