<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Fixture;

use Middag\Framework\Http\Contract\AuthenticatorInterface;

/**
 * An authenticator that records each decision in
 * {@see PreHandleProbe::$events} and answers from {@see self::$loggedIn}.
 *
 * @internal
 */
final class RecordingAuthenticator implements AuthenticatorInterface
{
    public static bool $loggedIn = true;

    public function login(int|string $userId, array $attributes = []): void {}

    public function logout(): void {}

    public function check(): bool
    {
        PreHandleProbe::$events[] = 'gate:check';

        return self::$loggedIn;
    }

    public function id(): ?int
    {
        return self::$loggedIn ? 7 : null;
    }

    public function user(): ?array
    {
        return self::$loggedIn ? ['id' => 7] : null;
    }

    public function loginPath(): string
    {
        return '/login';
    }

    public function endAllSessions(int|string $userId, bool $keepCurrent = false): void {}
}
