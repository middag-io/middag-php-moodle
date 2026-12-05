<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Security\Attribute;

use Attribute;

/**
 * The Moodle spelling of the CSRF declaration of a route.
 *
 * The framework's gate checks the sesskey of every unsafe request by default,
 * so `#[Sesskey]` and `#[Sesskey(require: true)]` only restate the check;
 * they count wherever they stand on the path of the action. The opt-out
 * `#[Sesskey(require: false)]` counts only in the body of the concrete
 * controller class, with the path rule of `#[Auth(login: false)]`: on the
 * executed method it wins, on the class it yields to any declaration of the
 * action that requires the check. It is the Moodle twin of the host-neutral
 * `#[Csrf(disabled: true)]`.
 *
 * It is read only for a controller that extends the adapter's
 * `AbstractController`; anywhere else the request is refused with a
 * `LogicException` that names the controller and the action.
 *
 *   #[Auth(login: false)]
 *   #[Sesskey(require: false)]
 *   public function receive(): JsonResponse { ... }
 *
 * @api
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
final readonly class Sesskey
{
    public function __construct(
        public bool $require = true,
    ) {}
}
