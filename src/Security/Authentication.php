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

use Middag\Moodle\Security\Contract\AuthenticationInterface;
use Middag\Moodle\Security\ValueObject\Sesskey;
use Middag\Moodle\Support\AuthSupport;
use Middag\Moodle\Support\SessionSupport;

/**
 * Moodle authentication adapter.
 *
 * Delegates session and login checks to Moodle via the boundary support layer.
 *
 * @api
 */
final class Authentication implements AuthenticationInterface
{
    public function requireLogin(?int $courseid = null, bool $autologinguest = true, bool $preventRedirect = false): void
    {
        AuthSupport::requireLogin($courseid, $autologinguest, preventredirect: $preventRedirect);
    }

    public function isLoggedIn(): bool
    {
        return AuthSupport::isLoggedIn();
    }

    public function isGuest(): bool
    {
        return AuthSupport::isGuest();
    }

    public function requireSesskey(): void
    {
        SessionSupport::requireSesskey();
    }

    public function confirmSesskey(string $token): bool
    {
        if ($token === '') {
            return false;
        }

        return (new Sesskey(SessionSupport::sesskey()))->matches($token);
    }
}
