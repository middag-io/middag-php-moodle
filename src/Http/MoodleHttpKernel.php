<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http;

use LogicException;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Contract\ControllerInterface;
use Middag\Framework\Http\HttpKernel;
use Middag\Moodle\Http\Contract\MoodleControllerInterface;
use Middag\Moodle\Http\Controller\AbstractApiController;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Security\Attribute\Sesskey;
use Middag\Moodle\Support\SessionSupport;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Moodle-flavored HTTP Kernel.
 *
 * Extends the framework's host-agnostic `HttpKernel` to apply
 * Moodle-specific attributes (#[Sesskey]) after the framework `Auth`
 * attribute has been processed, and to publish the CSRF token as a
 * JS-readable cookie.
 *
 * @api
 */
final class MoodleHttpKernel extends HttpKernel
{
    /** The request being handled, so the route hooks can mark it for the renderer. */
    private ?Request $currentRequest = null;

    /**
     * Publish the CSRF token to the browser alongside every response.
     *
     * The cookie is deliberately NOT httpOnly: the client has to read it. The
     * axios instance behind the Inertia client echoes it back as
     * `X-XSRF-TOKEN`, which {@see AbstractController::csrfTokenFromRequest()}
     * accepts — so Inertia visits satisfy the gate with no client change.
     * `SameSite=Lax` keeps it off cross-site requests.
     *
     * No secret is exposed: Moodle already puts the same sesskey in page URLs,
     * in form fields and in `M.cfg.sesskey`.
     */
    protected function handleSymfony(Request $symfonyRequest): Response
    {
        $this->currentRequest = $symfonyRequest;

        try {
            $response = parent::handleSymfony($symfonyRequest);
        } finally {
            $this->currentRequest = null;
        }

        $sesskey = SessionSupport::sesskey();

        if ($sesskey !== '') {
            $response->headers->setCookie(
                new Cookie('XSRF-TOKEN', $sesskey, 0, '/', null, false, false, false, Cookie::SAMESITE_LAX),
            );
        }

        return $response;
    }

    /**
     * Refuse #[Auth] on a controller that does not extend the adapter base.
     *
     * Only {@see AbstractController} enforces #[Auth]: its preHandle() applies
     * the login, capability and CSRF gates. A controller that implements the
     * contract itself, or any other controller, would receive the flags and
     * run without the checks, so a declaration anywhere on its path (the
     * class, the method, their ancestors and traits) is refused.
     *
     * @throws LogicException when a controller outside the base declares #[Auth]
     */
    protected function applyRouteAuth(ControllerInterface $controller, string $method): void
    {
        // An API controller answers JSON only (AbstractApiController::isJson()),
        // whatever the caller's Accept header says: its refusals must be JSON
        // too, never a login redirect that records the API URL as wantsurl.
        if ($controller instanceof AbstractApiController) {
            $this->currentRequest?->attributes->set(MoodleExceptionRenderer::JSON_ONLY_ATTRIBUTE, true);
        }

        // Each dispatch starts from the controller's baseline: a shared
        // controller, or one Request object dispatched twice, never carries the
        // previous route's flags or its passed checks into this one.
        if ($controller instanceof AbstractController) {
            $controller->beginRoute();
        }

        if (!$controller instanceof AbstractController && $this->declaresAuth($controller, $method)) {
            throw new LogicException(sprintf(
                '%s::%s declares #[Auth], but only controllers that extend %s enforce it; extend the adapter base controller.',
                $controller::class,
                $method,
                AbstractController::class,
            ));
        }

        parent::applyRouteAuth($controller, $method);
    }

    /**
     * Reads the `#[Sesskey]` attribute (method > class) and calls
     * `setRequireSesskey()` on the controller.
     *
     * With CSRF on by default, the attribute's job is the opt-out: a route or
     * class marked `#[Sesskey(require: false)]` reaches
     * `setRequireSesskey(false)` and skips the gate. `#[Sesskey]` with no
     * argument is now redundant but harmless.
     */
    protected function applyPlatformAuth(ControllerInterface $controller, string $method): void
    {
        $attrs = (new ReflectionMethod($controller, $method))->getAttributes(Sesskey::class);

        if ($attrs === []) {
            $attrs = (new ReflectionClass($controller))->getAttributes(Sesskey::class);
        }

        if ($attrs === []) {
            return;
        }

        /** @var Sesskey $sesskey */
        $sesskey = $attrs[0]->newInstance();

        if (!$controller instanceof MoodleControllerInterface) {
            return;
        }

        $controller->setRequireSesskey($sesskey->require);
    }

    /**
     * Whether #[Auth] is declared on the controller class, the action method,
     * or any of their ancestors and traits (nested traits included), following
     * each trait alias of the action back to the method it copies.
     */
    private function declaresAuth(object $controller, string $method): bool
    {
        return $this->declaresAuthIn(new ReflectionClass($controller), [strtolower($method)], []);
    }

    /**
     * @param ReflectionClass<object> $class
     * @param list<string>            $names lowercase method names that stand for the action in $class
     * @param array<string, true>     $seen  classes and traits already read with these names
     */
    private function declaresAuthIn(ReflectionClass $class, array $names, array $seen): bool
    {
        $key = strtolower($class->getName()) . '|' . implode(',', $names);

        if (isset($seen[$key])) {
            return false;
        }

        $seen[$key] = true;

        if ($class->getAttributes(Auth::class) !== []) {
            return true;
        }

        foreach ($names as $name) {
            if ($class->hasMethod($name) && $class->getMethod($name)->getAttributes(Auth::class) !== []) {
                return true;
            }
        }

        $aliases = $class->getTraitAliases();

        foreach ($class->getTraits() as $trait) {
            $traitNames = $names;

            foreach ($aliases as $alias => $original) {
                [$traitName, $originalMethod] = explode('::', $original, 2);

                if (in_array(strtolower($alias), $names, true) && strcasecmp($traitName, $trait->getName()) === 0) {
                    $traitNames[] = strtolower($originalMethod);
                }
            }

            if ($this->declaresAuthIn($trait, array_values(array_unique($traitNames)), $seen)) {
                return true;
            }
        }

        $parent = $class->getParentClass();

        return $parent instanceof ReflectionClass && $this->declaresAuthIn($parent, $names, $seen);
    }
}
