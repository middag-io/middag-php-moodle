<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// Stubs for the Moodle authenticator, the sesskey verifier and the login
// policy (tests/Http/Security). Each is driven by a $GLOBALS['__middag_test_*'] key.

// webservice/lib.php: the refusal class of webservice::authenticate_user().
if (!class_exists('webservice_access_exception', false)) {
    eval('class webservice_access_exception extends \moodle_exception { public function __construct($debuginfo = "") { parent::__construct("accessexception", "webservice", "", null, $debuginfo); } }');
}

// lib/moodlelib.php: the auth plugin of a user; change_password_url() answers
// $GLOBALS['__middag_test_change_password_url'] (null by default).
if (!function_exists('get_auth_plugin')) {
    function get_auth_plugin(string $auth): object
    {
        return new class {
            public function change_password_url(): ?object
            {
                $url = $GLOBALS['__middag_test_change_password_url'] ?? null;

                return $url === null ? null : new readonly class($url) {
                    public function __construct(private string $url) {}

                    public function out(bool $escaped = true): string
                    {
                        return $this->url;
                    }
                };
            }
        };
    }
}

// admin/tool/mfa: the second factor is ready when $GLOBALS['__middag_test_mfa_ready'] is true.
if (!class_exists('tool_mfa\manager', false)) {
    eval('namespace tool_mfa; class manager { public static function is_ready(): bool { return !empty($GLOBALS["__middag_test_mfa_ready"]); } }');
}
