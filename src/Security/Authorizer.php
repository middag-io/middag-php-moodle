<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Security;

use Middag\Moodle\Domain\Context\Enum\ContextLevel;
use Middag\Moodle\Security\Contract\AuthorizerInterface;

/**
 * Composed Moodle authorizer — delegates to dedicated adapters.
 *
 * Implements the composed `AuthorizerInterface` by delegating to
 * `authentication` and `capability` adapters.
 *
 * @api
 */
final readonly class Authorizer implements AuthorizerInterface
{
    private Authentication $authentication;

    private MoodleCapabilityChecker $capability;

    public function __construct()
    {
        $this->authentication = new Authentication();
        $this->capability = new MoodleCapabilityChecker();
    }

    public function requireLogin(?int $courseid = null, bool $autologinguest = true, bool $preventRedirect = false): void
    {
        $this->authentication->requireLogin($courseid, $autologinguest, $preventRedirect);
    }

    public function isLoggedIn(): bool
    {
        return $this->authentication->isLoggedIn();
    }

    public function isGuest(): bool
    {
        return $this->authentication->isGuest();
    }

    public function requireSesskey(): void
    {
        $this->authentication->requireSesskey();
    }

    public function confirmSesskey(string $token): bool
    {
        return $this->authentication->confirmSesskey($token);
    }

    public function can(string $capability, ContextLevel $contextlevel = ContextLevel::System, int $instanceid = 0, ?int $userid = null): bool
    {
        return $this->capability->can($capability, $contextlevel, $instanceid, $userid);
    }

    public function authorize(string $capability, ContextLevel $contextlevel = ContextLevel::System, int $instanceid = 0, ?int $userid = null): void
    {
        $this->capability->authorize($capability, $contextlevel, $instanceid, $userid);
    }
}
