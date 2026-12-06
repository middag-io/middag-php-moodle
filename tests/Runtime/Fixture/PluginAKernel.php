<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use Closure;
use Middag\Moodle\Runtime\Kernel;
use Psr\Container\ContainerInterface;

/** A fixture plugin kernel; the builder and the modules come from FixtureComposition. */
final class PluginAKernel extends Kernel
{
    protected static function componentName(): string
    {
        return 'local_plugina';
    }

    protected static function facadeBase(): string
    {
        return PluginAFacade::class;
    }

    protected static function modelBase(): string
    {
        return PluginAModel::class;
    }

    protected static function builder(): Closure
    {
        return FixtureComposition::builderFor(self::class, self::componentName());
    }

    protected static function modulePlugins(): array
    {
        return ['local_plugina_module'];
    }

    protected static function modules(ContainerInterface $container): array
    {
        return FixtureComposition::modulesFor(self::class);
    }
}
