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
use Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface;
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyComposition;
use Middag\Moodle\Tests\Privacy\Fixture\SpyRepository;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

/**
 * The repository is a definition under the interface id, not an alias, and
 * carries `middag.host_entry`: an alias carries no tags.
 *
 * @internal
 */
#[CoversClass(PrivacyProvider::class)]
#[RunTestsInSeparateProcesses]
final class PrivacyProviderHostEntryTest extends KernelTestCase
{
    #[Test]
    public function aTaggedDefinitionIsReadableThroughTheKernel(): void
    {
        PrivacyComposition::install(ProductAKernel::class, 'local_producta');

        self::assertInstanceOf(SpyRepository::class, ProductAKernel::get(PrivacyRepositoryInterface::class));
    }

    #[Test]
    public function anAliasIsNotReadable(): void
    {
        PrivacyComposition::install(ProductAKernel::class, 'local_producta', [], static function (ContainerBuilder $builder): void {
            $builder->removeDefinition(PrivacyRepositoryInterface::class);
            $builder->register('shop.privacy_repository', SpyRepository::class)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
            $builder->setAlias(PrivacyRepositoryInterface::class, 'shop.privacy_repository');
        });

        $this->expectException(ServiceNotFoundException::class);
        $this->expectExceptionMessage('middag.host_entry');

        PrivacyProvider::get_contexts_for_userid(ProductAKernel::class, 1);
    }
}
