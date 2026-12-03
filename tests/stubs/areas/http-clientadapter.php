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
 * Per-area Moodle stubs for Middag\Moodle\Http\Client\HttpClientAdapter coverage.
 *
 * The adapter constructor seeds its default User-Agent header from Moodle's
 * core_useragent::get_moodlebot_useragent(). moodle-stubs declare that class for
 * PHPStan only; it is not autoloadable in the test runtime, so this file provides
 * a deterministic stand-in. Guarded with !class_exists so the file stays additive
 * and order-independent; the filename is unique to this class per the
 * parallel-writer doctrine.
 */

// Stub: core_useragent — only get_moodlebot_useragent() is consumed by the
// adapter (as the default User-Agent header). Returns a deterministic value so
// tests can assert the header the adapter attaches to outgoing requests.
if (!class_exists('core_useragent', false)) {
    class core_useragent
    {
        public static function get_moodlebot_useragent(): string
        {
            return 'MoodleBot/1.0 (+https://moodle.test)';
        }
    }
}

// Stub: core\files\curl_security_helper_base — the abstract type the adapter
// accepts as its destination checker. Moodle autoloads it from
// lib/classes/files/; here it is declared so tests can inject a fake. The
// concrete core\files\curl_security_helper is deliberately not stubbed, so an
// adapter built without an injected helper runs no destination check in tests.
if (!class_exists('core\files\curl_security_helper_base', false)) {
    eval('namespace core\files; abstract class curl_security_helper_base { abstract public function url_is_blocked($url); abstract public function get_blocked_url_string(); }');
}
