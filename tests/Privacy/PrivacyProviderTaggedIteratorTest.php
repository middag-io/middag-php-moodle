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

use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Privacy\PrivacyProviders;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyComposition;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyLog;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The providers come from `middag.privacy_providers`, a tagged definition
 * joins it, a priority orders it, and nothing scans the container at run time.
 *
 * @internal
 */
#[CoversClass(PrivacyProvider::class)]
#[CoversClass(PrivacyProviders::class)]
#[RunTestsInSeparateProcesses]
final class PrivacyProviderTaggedIteratorTest extends KernelTestCase
{
    #[Test]
    public function theProvidersServiceIsAHostEntry(): void
    {
        PrivacyComposition::install(PluginAKernel::class, 'local_plugina');

        $providers = PluginAKernel::get('middag.privacy_providers');

        self::assertInstanceOf(PrivacyProviders::class, $providers);
        self::assertSame(['provider.a', 'provider.b'], array_keys(iterator_to_array($providers)));

        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);
        $definition = $builder->getDefinition('middag.privacy_providers');

        self::assertTrue($definition->hasTag(HostVisibilityPass::HOST_ENTRY_TAG));
        self::assertInstanceOf(ServiceLocatorArgument::class, $definition->getArgument(0));
        self::assertSame('privacy.provider', $definition->getArgument(0)->getTaggedIteratorArgument()?->getTag());
    }

    #[Test]
    public function aTaggedDefinitionJoinsAndThePriorityOrdersIt(): void
    {
        PrivacyComposition::install(PluginAKernel::class, 'local_plugina', ['low' => -5, 'plain' => 0, 'high' => 10]);

        PrivacyProvider::get_contexts_for_userid(PluginAKernel::class, 1);

        self::assertSame(['repository:add:1', 'high:add:1', 'plain:add:1', 'low:add:1'], PrivacyLog::$calls);
    }

    #[Test]
    public function noRunTimeScanOfTheContainerHappens(): void
    {
        $source = (string) file_get_contents((string) (new ReflectionClass(PrivacyProvider::class))->getFileName());

        self::assertStringNotContainsString('findTaggedServiceIds', $source);
        self::assertStringNotContainsString('getServiceIds', $source);
        self::assertStringNotContainsString('container()', $source);
    }
}
