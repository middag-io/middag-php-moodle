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

use Middag\Framework\Http\Security\AbstractCsrfTokenVerifier;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * The framework's CSRF check over Moodle's sesskey.
 *
 * The framework method runs unchanged: safe methods pass, the same-origin
 * check refuses a cross-site request, then any candidate that equals the
 * session's sesskey in constant time validates. The candidates are the
 * framework's (`X-CSRF-Token`, `X-XSRF-TOKEN`, `_token`) plus `sesskey` in the
 * query and in the payload. The sesskey is read only on a session entry; an
 * empty candidate or an empty sesskey never validates, and
 * `$USER->ignoresesskey` is not read. The token id is ignored: Moodle keeps
 * one sesskey per session.
 *
 * @internal
 */
final class SesskeyTokenCheck extends AbstractCsrfTokenVerifier
{
    public const string SESSKEY_FIELD = 'sesskey';

    /** The session's sesskey, or an empty string on an entry without a session. */
    public static function sessionKey(): string
    {
        if (!MoodleEntry::hasSession()) {
            return '';
        }

        // Moodle answers false when the session holds no user yet.
        return sesskey() ?: '';
    }

    public function getToken(Request $request, string $tokenId): string
    {
        return self::sessionKey();
    }

    protected function candidates(Request $request): array
    {
        $values = parent::candidates($request);
        $values[] = $request->query->all()[self::SESSKEY_FIELD] ?? null;

        try {
            $values[] = $request->getPayload()->all()[self::SESSKEY_FIELD] ?? null;
        } catch (Throwable) {
            // A body that is not a form or JSON carries no field.
        }

        return array_values(array_unique(array_filter(
            $values,
            static fn (mixed $value): bool => \is_string($value) && $value !== '',
        )));
    }

    protected function isTokenValid(Request $request, string $tokenId, string $value): bool
    {
        $key = self::sessionKey();

        return $key !== '' && $value !== '' && hash_equals($key, $value);
    }
}
