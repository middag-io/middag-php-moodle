<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Logging;

/**
 * Writes line breaks and control characters as text, so what somebody typed
 * stays inside its own line of the log. The line breaks of Unicode count too:
 * some log viewers split on them.
 *
 * @internal
 */
final class OneLine
{
    private function __construct() {}

    public static function of(string $text): string
    {
        $escaped = preg_replace_callback(
            '/[\x00-\x08\x0A-\x1F\x7F]/',
            static fn (array $found): string => match ($found[0]) {
                "\n" => '\n',
                "\r" => '\r',
                default => sprintf('\x%02X', ord($found[0])),
            },
            $text,
        ) ?? '';

        return str_replace(["\u{2028}", "\u{2029}", "\u{0085}"], ['\u2028', '\u2029', '\u0085'], $escaped);
    }
}
