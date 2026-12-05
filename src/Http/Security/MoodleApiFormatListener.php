<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Security;

use Closure;
use Middag\Moodle\Http\Controller\AbstractApiController;
use Middag\Moodle\Http\MoodleExceptionRenderer;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Marks a request routed to an {@see AbstractApiController} as JSON, after
 * the router (32) and before the access gate: an API controller answers JSON
 * on every request, so the gate's login refusal is always the 401 and an
 * error is always the JSON envelope. The `X-Inertia` header is dropped: an
 * API route answers no Inertia visit.
 *
 * @internal
 */
final class MoodleApiFormatListener
{
    public const int PRIORITY = 16;

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $controller = $request->attributes->get('_controller');

        $class = match (true) {
            \is_array($controller) && isset($controller[0]) => \is_object($controller[0]) ? $controller[0]::class : $controller[0],
            \is_string($controller) => explode('::', $controller, 2)[0],
            \is_object($controller) && !$controller instanceof Closure => $controller::class,
            default => null,
        };

        if (\is_string($class) && is_a($class, AbstractApiController::class, true)) {
            $request->attributes->set('_format', 'json');
            $request->attributes->set(MoodleExceptionRenderer::JSON_ONLY_ATTRIBUTE, true);
            // An API controller never answers an Inertia visit.
            $request->headers->remove('X-Inertia');
        }
    }
}
