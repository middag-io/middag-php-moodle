<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace local_fixtureone\app;

use Closure;
use local_fixtureone\task\queue_task;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\Kernel as BaseKernel;
use Middag\Moodle\Tests\Integration\Fixture\FixtureComposition;
use Psr\Container\ContainerInterface;

// Cron and callbacks may load this class before lib.php: register the
// library's autoloader first.
require_once __DIR__ . '/../../lib.php';

/**
 * Plugin kernel of the fixture.
 */
final class Kernel extends BaseKernel
{
    public const string COMPONENT = 'local_fixtureone';

    protected static function componentName(): string
    {
        return self::COMPONENT;
    }

    protected static function facadeBase(): string
    {
        return PluginFacade::class;
    }

    protected static function modelBase(): string
    {
        return PluginModel::class;
    }

    protected static function builder(): Closure
    {
        return static fn (RouterInterface $router): ContainerInterface => FixtureComposition::build(
            $router,
            self::COMPONENT,
            dirname(__DIR__, 2),
            [PluginHookFacade::class],
            [HomeController::class],
            ['app/{Kernel,PluginFacade,PluginHookFacade,PluginModel}.php', 'external', 'privacy', 'route', 'task'],
            queue_task::class,
        );
    }
}
