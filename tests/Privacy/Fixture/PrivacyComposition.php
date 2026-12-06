<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Privacy\Fixture;

use Closure;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface;
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Installs a fixture product with the spy repository and the named providers.
 *
 * @internal
 */
final class PrivacyComposition
{
    /**
     * @param class-string<Kernel>                 $kernel
     * @param array<string, int>                   $providers provider name to tag priority, registered in this order
     * @param null|Closure(ContainerBuilder): void $extra
     */
    public static function install(string $kernel, string $component, array $providers = ['a' => 0, 'b' => 0], ?Closure $extra = null): void
    {
        PrivacyLog::reset();

        EntryComposition::install($kernel, $component, static function (ContainerBuilder $builder) use ($providers, $extra): void {
            $builder->register(PrivacyRepositoryInterface::class, SpyRepository::class)
                ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

            foreach ($providers as $name => $priority) {
                $builder->register('provider.' . $name, SpyProvider::class)
                    ->setArguments([$name])
                    ->addTag(PrivacyProvider::PROVIDER_TAG, ['priority' => $priority]);
            }

            if ($extra instanceof Closure) {
                $extra($builder);
            }
        });
    }
}
