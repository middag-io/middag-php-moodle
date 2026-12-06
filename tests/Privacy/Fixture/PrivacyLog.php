<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Privacy\Fixture;

use RuntimeException;

/**
 * What the spy repository and providers saw, and the failure they raise.
 *
 * @internal
 */
final class PrivacyLog
{
    /** @var list<string> "<who>:<operation>:<argument>" in call order */
    public static array $calls = [];

    /** Who throws: "repository" or a provider name; null for nobody. */
    public static ?string $failOn = null;

    /** @var array<string, true> data still stored, by holder */
    public static array $store = [];

    public static function reset(): void
    {
        self::$calls = [];
        self::$failOn = null;
        self::$store = [];
    }

    public static function record(string $who, string $operation, string $argument): void
    {
        self::$calls[] = $who . ':' . $operation . ':' . $argument;

        if (self::$failOn === $who) {
            throw new RuntimeException('failure of ' . $who);
        }
    }
}
