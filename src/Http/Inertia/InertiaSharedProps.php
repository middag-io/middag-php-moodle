<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Inertia;

use Closure;
use core\context\system;
use core\output\user_picture;
use Middag\Framework\Http\Inertia\SharedPropsProviderInterface;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Ui\Navigation\Contract\NavigationRegistryInterface;
use Middag\Ui\Navigation\NavigationTree;
use Middag\Ui\Shared\ValueObject\Identity;
use Middag\Ui\Shared\ValueObject\SharedAuth;
use Middag\Ui\Shared\ValueObject\SharedTheme;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * The Moodle shared props of one product, as a provider service of its
 * container (tag `middag.inertia.shared_props`): `navigation`, `auth` (the
 * user and the capabilities it holds), `theme`, `scope` and `locale`. The
 * framework's `InertiaRequestListener` calls {@see self::provide()} once, on
 * the main request it serves. `navigation` and `auth` are closures the
 * framework resolves when the page is built, after the gate; the rest are
 * plain values.
 *
 * The other shared props come from the framework's listeners: `flash` and
 * `errors` from the session listeners (with Moodle's notification queue
 * merged into `flash`), `csrfToken` from the CSRF token share listener. The
 * provider never returns those reserved keys.
 *
 * - `navigation` is the tree of the product's navigation registry, with the
 *   active route read from the `_route` attribute the router set on the main
 *   request the listener passes; with no registry bound it is an empty tree.
 * - `auth.capabilities` lists only what the product declared: the keys of its
 *   {@see MoodleCapabilityMap} whose Moodle capability the user holds in the
 *   system context. The library shares no capability of its own, so a product
 *   that declares none shares an empty list.
 *
 * @internal
 */
final readonly class InertiaSharedProps implements SharedPropsProviderInterface
{
    public function __construct(
        private MoodleCapabilityMap $capabilities,
        private ?NavigationRegistryInterface $navigation = null,
    ) {}

    /**
     * @return array{navigation: Closure(): array<string, mixed>, auth: Closure(): array<string, mixed>, theme: array<string, mixed>, scope: stdClass, locale: string}
     */
    public function provide(Request $request): array
    {
        return [
            // Lazy: resolved when the page is built, after the gate accepted
            // the request, so a refused request reads no user and no capability.
            'navigation' => fn (): array => $this->navigation($request)->jsonSerialize(),
            'auth' => fn (): array => $this->auth()->jsonSerialize(),
            'theme' => (new SharedTheme())->jsonSerialize(),
            // Extensions add scope data through their own providers; the base
            // is an empty object (`{}` on the wire).
            'scope' => new stdClass(),
            'locale' => current_language(),
        ];
    }

    public function navigation(Request $request): NavigationTree
    {
        if (!$this->navigation instanceof NavigationRegistryInterface) {
            return new NavigationTree();
        }

        $route = $request->attributes->get('_route');

        return $this->navigation->build(\is_string($route) ? $route : '');
    }

    /**
     * The current user. The id is the string form of the Moodle user id;
     * email and avatar are left off the wire when absent.
     */
    public function auth(): SharedAuth
    {
        global $USER, $PAGE;

        $avatarUrl = null;

        try {
            $picture = new user_picture($USER);
            $picture->size = 100;
            $avatarUrl = $picture->get_url($PAGE)->out(false);
        } catch (Throwable) {
            // Avatar unavailable: omitted from the wire.
        }

        $email = $USER->email ?? '';

        return new SharedAuth(
            identity: new Identity(
                id: (string) $USER->id,
                name: fullname($USER),
                email: $email === '' ? null : $email,
                avatarUrl: $avatarUrl === '' ? null : $avatarUrl,
            ),
            capabilities: $this->heldCapabilities(),
        );
    }

    /**
     * @return list<string> the declared keys whose Moodle capability the user holds
     */
    private function heldCapabilities(): array
    {
        $held = [];
        $context = null;

        foreach ($this->capabilities->all() as $key => $capability) {
            // A capability no plugin defines is skipped: has_capability() would
            // emit a debugging() notice for it.
            if (!get_capability_info($capability, false) instanceof stdClass) {
                continue;
            }

            $context ??= system::instance();

            if (has_capability($capability, $context)) {
                $held[] = (string) $key;
            }
        }

        return $held;
    }
}
