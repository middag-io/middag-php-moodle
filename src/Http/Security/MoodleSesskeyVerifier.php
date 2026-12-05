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

use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Framework\Http\Security\SafeRequest;
use Symfony\Component\HttpFoundation\Request;

/**
 * The CSRF strategy of the access gate on Moodle: the sesskey.
 *
 * Two cases are decided here, before the framework method:
 *
 * - a stateless request (a token Moodle accepted, or Moodle's web-service
 *   server) is valid without a token and before the origin check, because it
 *   carries no session cookie to ride; the authenticator that ran `check()` in
 *   the same gate decision says whether it is;
 * - a `#[Sesskey(require: false)]` opt-out in the body of the concrete
 *   controller ({@see SesskeyDeclarationReader}).
 *
 * Every other request goes through the framework's `AbstractCsrfTokenVerifier`
 * unchanged ({@see SesskeyTokenCheck}). The framework method is final, so the
 * verifier composes it instead of extending it.
 *
 * @internal
 */
final readonly class MoodleSesskeyVerifier implements CsrfTokenVerifierInterface
{
    private SesskeyTokenCheck $check;

    public function __construct(
        private MoodleAuthenticator $authenticator,
        private SesskeyDeclarationReader $declarations = new SesskeyDeclarationReader(),
    ) {
        $this->check = new SesskeyTokenCheck();
    }

    public function getToken(Request $request, string $tokenId): string
    {
        return $this->check->getToken($request, $tokenId);
    }

    public function isRequestValid(Request $request, string $tokenId): bool
    {
        if (SafeRequest::check($request)) {
            return true;
        }

        if ($this->authenticator->isStateless($request)) {
            return true;
        }

        if ($this->declarations->optsOut($request)) {
            return true;
        }

        return $this->check->isRequestValid($request, $tokenId);
    }
}
