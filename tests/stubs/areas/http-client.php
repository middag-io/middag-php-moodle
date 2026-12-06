<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

/*
 * Per-area Moodle stubs for the outbound HTTP client (MoodleBootstrap::httpClient()
 * and Middag\Moodle\Http\Client\MoodleDestinationGuard).
 *
 * moodle-stubs declare these classes for PHPStan only; they are not autoloadable
 * in the test runtime. Guarded with !class_exists so the file stays additive and
 * order-independent.
 */

// Stub: core_useragent — the client's default User-Agent header.
if (!class_exists('core_useragent', false)) {
    class core_useragent
    {
        public static function get_moodlebot_useragent(): string
        {
            return 'MoodleBot/1.0 (+https://moodle.test)';
        }
    }
}

// Stub: core\files\curl_security_helper_base — the abstract type the guard
// takes as Moodle's destination check, so unit tests inject a fake. The concrete
// core\files\curl_security_helper is deliberately not stubbed:
// MoodleDestinationGuard::fromMoodle() refuses to build without it.
if (!class_exists('core\files\curl_security_helper_base', false)) {
    eval('namespace core\files; abstract class curl_security_helper_base { abstract public function url_is_blocked($url); abstract public function get_blocked_url_string(); }');
}
