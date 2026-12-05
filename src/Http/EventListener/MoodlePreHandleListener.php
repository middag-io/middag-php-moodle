<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\EventListener;

use Middag\Moodle\Http\Contract\MoodleControllerInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;

/**
 * Calls `preHandle()` on a controller that implements
 * {@see MoodleControllerInterface}.
 *
 * It runs on `kernel.controller` at priority 40, after the access gate (128),
 * the token share (118) and the route middleware (64), and after the
 * framework's controller lifecycle listener has handed the request to the
 * controller. A request the gate refused replaced its controller and stopped
 * propagation, so it never reaches this listener. The arguments and the action
 * run after it.
 *
 * It decides no access of its own: it carries the course and enrolment check of
 * `require_login($course, $cm)` that the controller declares.
 *
 * @internal
 */
final class MoodlePreHandleListener
{
    /** Below the gate, the token share and the route middleware; no Moodle listener sits at 64 or above. */
    public const int PRIORITY = 40;

    public function __invoke(ControllerEvent $event): void
    {
        $controller = $event->getController();
        $instance = \is_array($controller) ? $controller[0] : $controller;

        if ($instance instanceof MoodleControllerInterface) {
            $instance->preHandle();
        }
    }
}
