<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security\Fixture;

use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ControllerEvent;

/**
 * What ran for a request: a stand-in for the route middleware (priority 63 on
 * `kernel.controller`), the argument step and the action.
 *
 * @internal
 */
final class AccessLog
{
    /** @var list<string> */
    public static array $events = [];

    public static function middleware(ControllerEvent $event): void
    {
        self::$events[] = 'middleware';
    }

    public static function arguments(ControllerArgumentsEvent $event): void
    {
        // A refusal replaces the controller: only the real action counts.
        $controller = $event->getController();

        if (\is_array($controller) && ($controller[0] instanceof AccessPageController || $controller[0] instanceof AccessApiController)) {
            self::$events[] = 'arguments';
        }
    }
}
