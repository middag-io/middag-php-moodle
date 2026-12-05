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
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Framework\Persistence\Model;
use Middag\Moodle\Runtime\Kernel;
use Psr\Container\ContainerInterface;

/** A fixture product whose slots a test chooses. */
final class ProductCKernel extends Kernel
{
    /** @var class-string<AbstractFacade> */
    public static string $facade = ProductAFacade::class;

    /** @var class-string<Model> */
    public static string $model = ProductAModel::class;

    protected static function componentName(): string
    {
        return 'local_productc';
    }

    protected static function facadeBase(): string
    {
        return self::$facade;
    }

    protected static function modelBase(): string
    {
        return self::$model;
    }

    protected static function builder(): Closure
    {
        return FixtureComposition::builderFor(self::class, self::componentName());
    }

    protected static function modules(ContainerInterface $container): array
    {
        return FixtureComposition::modulesFor(self::class);
    }
}
