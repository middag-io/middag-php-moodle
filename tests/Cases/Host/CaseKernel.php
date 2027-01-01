<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

use Closure;
use Middag\Framework\Kernel\Module\ModuleLoader;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\Kernel;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;

/** The kernel of the plugin, over the application of one set of cases. */
abstract class CaseKernel extends Kernel
{
    public const string COMPONENT = 'local_cases';

    private static ?Request $asked = null;

    /** @var class-string<self> */
    private static string $current = 'local_cases\app\Kernel';

    /** @return class-string<self> the kernel that a task of this process uses */
    final public static function current(): string
    {
        return self::$current;
    }

    /** @param class-string<self> $kernel */
    final public static function use(string $kernel): void
    {
        self::$current = $kernel;
    }

    /** What a page of the test asks. A page of the site reads the globals. */
    final public static function asks(Request $request): void
    {
        self::$asked = $request;
    }

    public static function request(?string $baseUrl = null): Request
    {
        return self::$asked ?? parent::request($baseUrl);
    }

    /** @return array{0: string, 1: array<string, mixed>} the folder of the application, and its options */
    abstract protected static function started(): array;

    protected static function componentName(): string
    {
        return self::COMPONENT;
    }

    protected static function facadeBase(): string
    {
        return CaseFacade::class;
    }

    protected static function modelBase(): string
    {
        return CaseModel::class;
    }

    protected static function builder(): Closure
    {
        return static fn (RouterInterface $router): ContainerInterface => Composition::build($router, ...static::started());
    }

    protected static function modules(ContainerInterface $container): array
    {
        // The ones that are on, in the order in which one needs the other.
        $enabled = $container instanceof ContainerBuilder ? $container->getParameter(ModuleLoader::ENABLED_PARAMETER) : [];

        return (new ModuleLoader(static::started()[1]['modules'] ?? []))->modulesOf($enabled);
    }
}
