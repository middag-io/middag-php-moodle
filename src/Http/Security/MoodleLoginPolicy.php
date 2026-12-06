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
use Middag\Framework\Http\Security\Contract\HostLoginPolicyInterface;
use Middag\Moodle\Http\Controller\AbstractApiController;
use Middag\Moodle\Http\RequestOrigin;
use Symfony\Component\HttpFoundation\Request;

/**
 * Moodle's login policy for the framework's gate listener.
 *
 * - `$CFG->forcelogin`: a page that the gate granted as public
 *   (`#[Auth(login: false)]`) asks for the login through the authenticator, as
 *   Moodle's `require_course_login()` does (`lib/moodlelib.php`, the
 *   `forcelogin` branch), with the same refusal as a route that requires
 *   login; a guest is refused like a visitor. A route of an
 *   {@see AbstractApiController} stays open, as Moodle's external functions
 *   declared `loginrequired => false` stay open behind
 *   `lib/ajax/service-nologin.php` with `forcelogin` on.
 * - The page asked for survives the login: Moodle's login page reads
 *   `$SESSION->wantsurl`, so the refused page is written there, from the
 *   origin of `$CFG->wwwroot` and the local path the framework validated,
 *   never from the `Host` header.
 *
 * @internal
 */
final readonly class MoodleLoginPolicy implements HostLoginPolicyInterface
{
    public function __construct(
        private MoodleAuthenticator $authenticator,
    ) {}

    public function loginRequired(Request $request): bool
    {
        $class = $this->classOf($request->attributes->get('_controller'));

        return $this->forcelogin($class !== null && is_a($class, AbstractApiController::class, true));
    }

    /**
     * The same rule for an action a callback decides: the decided class says
     * whether it is an API, never the route of the request being served.
     *
     * @param class-string $class
     */
    public function loginRequiredForAction(string $class): bool
    {
        return $this->forcelogin(is_a($class, AbstractApiController::class, true));
    }

    public function rememberTarget(Request $request, string $localTarget): void
    {
        $session = $GLOBALS['SESSION'] ?? null;

        if (!\is_object($session)) {
            return;
        }

        $session->wantsurl = RequestOrigin::origin() . $localTarget;
    }

    private function forcelogin(bool $api): bool
    {
        if (empty($GLOBALS['CFG']->forcelogin) || $api) {
            return false;
        }

        return !$this->authenticator->check();
    }

    private function classOf(mixed $controller): ?string
    {
        $class = match (true) {
            \is_array($controller) && isset($controller[0]) => \is_object($controller[0]) ? $controller[0]::class : $controller[0],
            \is_string($controller) => explode('::', $controller, 2)[0],
            \is_object($controller) && !$controller instanceof Closure => $controller::class,
            default => null,
        };

        return \is_string($class) ? $class : null;
    }
}
