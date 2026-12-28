<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use core\exception\require_login_exception;

/*
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

/*
 * Moodle function/class stubs for the config/context/session/page/theme/auth
 * Support wrappers. Guarded with !function_exists / !class_exists so the file
 * is order-independent and purely additive (mirrors tests/stubs/support/request.php).
 * Dynamic returns are driven via $GLOBALS['__middag_test_*'] so tests stay in control.
 */

// --- Session / auth functions (SessionSupport, AuthSupport) ---

if (!function_exists('confirm_sesskey')) {
    function confirm_sesskey(?string $sesskey = null): bool
    {
        return $GLOBALS['__middag_test_sesskey_valid'] ?? true;
    }
}

if (!function_exists('require_sesskey')) {
    function require_sesskey(): void
    {
        $GLOBALS['__middag_test_require_sesskey_called'] = true;
    }
}

if (!function_exists('sesskey')) {
    function sesskey(): string
    {
        return $GLOBALS['__middag_test_sesskey'] ?? 'sesskey000';
    }
}

if (!function_exists('isloggedin')) {
    function isloggedin(): bool
    {
        return $GLOBALS['__middag_test_isloggedin'] ?? true;
    }
}

if (!function_exists('isguestuser')) {
    function isguestuser(mixed $user = null): bool
    {
        return $GLOBALS['__middag_test_isguest'] ?? false;
    }
}

if (!function_exists('require_login')) {
    function require_login(mixed $courseorid = null, bool $autologinguest = true, mixed $cm = null, bool $setwantsurltome = true, bool $preventredirect = false): void
    {
        $GLOBALS['__middag_test_require_login'] = [$courseorid, $autologinguest, $cm, $setwantsurltome, $preventredirect];
        $GLOBALS['__middag_test_require_login_calls'] = ($GLOBALS['__middag_test_require_login_calls'] ?? 0) + 1;

        // A refusal or a failure the test chooses (a moodle_exception with a
        // code, a dml_exception), thrown as Moodle would.
        if (($GLOBALS['__middag_test_require_login_throws'] ?? null) instanceof Throwable) {
            throw $GLOBALS['__middag_test_require_login_throws'];
        }

        // As Moodle does for a caller who is not logged in: throw when asked
        // not to redirect, otherwise the redirect would end the request.
        if (!empty($GLOBALS['__middag_test_require_login_refuses'])) {
            if ($preventredirect) {
                throw new require_login_exception('You are not logged in');
            }

            $GLOBALS['__middag_test_require_login_redirected'] = true;
        }
    }
}

if (!function_exists('complete_user_login')) {
    // Mirrors the real contract (moodlelib.php): every return path yields the
    // populated $USER object — a falsy return is impossible on a real host.
    function complete_user_login(object $user, array $extrauserinfo = []): object
    {
        $GLOBALS['__middag_test_complete_login_extrauserinfo'] = $extrauserinfo;

        return $GLOBALS['__middag_test_complete_login'] ?? $user;
    }
}

if (!function_exists('get_admin')) {
    function get_admin(): mixed
    {
        // Real Moodle returns stdClass|false — false (not null) when there is
        // no site admin. Default to false so the no-admin branch exercises the
        // adapter's false-normalisation instead of hiding it.
        return $GLOBALS['__middag_test_admin'] ?? false;
    }
}

// --- core\session\manager (SessionSupport::destroyUserSessions / setUser, and
// the session state MoodleSessionStorage reads: is_session_active() answers
// $GLOBALS['__middag_test_session_active'], true unless a test closes it;
// write_close() closes it; login_user() regenerates the id; init_empty_session()
// keeps $SESSION->notifications and replaces the rest of $_SESSION;
// supports_cookies() answers $GLOBALS['__middag_test_cookies_supported'], true
// unless a test plays a Moodle 5.3 route declared with cookies: false) ---

if (!class_exists('core\session\manager', false)) {
    eval('namespace core\session; class manager {
        public static function destroy_user_sessions($userid, $except = "") { $GLOBALS["__middag_test_destroyed_sessions"] = [$userid, $except]; foreach ($GLOBALS["__middag_test_sessions"] ?? [] as $sid => $owner) { if ($owner === $userid && $sid !== $except) { unset($GLOBALS["__middag_test_sessions"][$sid]); } } }
        public static function set_user($user) { $GLOBALS["USER"] = $user; $GLOBALS["__middag_test_session_user"] = $user; }
        public static function is_loggedinas() { return !empty($GLOBALS["USER"]->realuser); }
        public static function is_session_active() { return $GLOBALS["__middag_test_session_active"] ?? true; }
        public static function supports_cookies() { return $GLOBALS["__middag_test_cookies_supported"] ?? (\defined("NO_MOODLE_COOKIES") ? !NO_MOODLE_COOKIES : true); }
        public static function write_close() { $GLOBALS["__middag_test_session_active"] = false; }
        public static function login_user($user) { $GLOBALS["USER"] = $user; $GLOBALS["__middag_test_session_id"] = "regenerated-" . $user->id; }
        public static function init_empty_session() {
            $notifications = $GLOBALS["SESSION"]->notifications ?? [];
            $_SESSION = [];
            $_SESSION["SESSION"] = new \stdClass();
            $_SESSION["SESSION"]->notifications = $notifications;
            $_SESSION["USER"] = new \stdClass();
            $_SESSION["USER"]->id = 0;
            $GLOBALS["SESSION"] = $_SESSION["SESSION"];
            $GLOBALS["USER"] = $_SESSION["USER"];
        }
    }');
}

// setup_user(null) logs in the cron user, which Moodle builds from the admin (id 2).
// Moodle throws a coding_exception outside a CLI script; a test that plays a web
// request sets __middag_test_web to get the same refusal.
if (!class_exists('core\cron', false)) {
    eval('namespace core; class cron {
        public static function setup_user($user = null) { if (!empty($GLOBALS["__middag_test_web"])) { throw new \LogicException("cron::setup_user() is only for CLI scripts."); } $GLOBALS["__middag_test_cron_user"] = $user; if (!empty($GLOBALS["__middag_test_cron_sets_user"])) { $GLOBALS["USER"] = $user ?? (object) ["id" => 2]; } }
        public static function prepare_core_renderer($restore = false) { $GLOBALS["__middag_test_cron_renderer"][] = $restore; }
        public static function reset_user_cache() { $GLOBALS["__middag_test_cron_reset"] = true; }
    }');
}

// --- Page / output functions (PageSupport) ---

if (!function_exists('markdown_to_html')) {
    function markdown_to_html(string $text, bool $filter = true): string
    {
        return '<markdown>' . $text . '</markdown>';
    }
}

if (!function_exists('format_string')) {
    // Moodle keeps the text of the language and strips the tags.
    function format_string(mixed $string, bool $striplinks = true, mixed $options = null): string
    {
        return strip_tags((string) $string);
    }
}

if (!defined('FORMAT_MARKDOWN')) {
    define('FORMAT_MARKDOWN', '4');
}

if (!function_exists('format_text')) {
    function format_text(string $text, mixed $format = null, mixed $options = null): string
    {
        return '<markdown>' . $text . '</markdown>';
    }
}

if (!function_exists('admin_externalpage_setup')) {
    function admin_externalpage_setup(string $section, mixed $extrapageparams = '', mixed $extraurlparams = null, mixed $actualurl = '', mixed $options = []): void
    {
        $GLOBALS['__middag_test_admin_externalpage'] = $section;
    }
}

if (!function_exists('admin_get_root')) {
    function admin_get_root(bool $fromcache = true, bool $requirefulltree = true): mixed
    {
        return $GLOBALS['__middag_test_admin_root'] ?? null;
    }
}

// --- core\context\* namespaced classes (4.2+) used by ContextSupport ---
// core\context (base) and core\context\system are provided by tests/bootstrap.php;
// the remaining typed subclasses are added here so the wrappers' declared return
// types resolve and ::instance() yields an instance of the correct subtype.

foreach (['course', 'module', 'coursecat', 'user', 'block'] as $middagContextType) {
    if (!class_exists('core\context\\' . $middagContextType, false)) {
        eval('namespace core\context; class ' . $middagContextType . ' extends \core\context {
            public static function instance($id = 0, $strictness = \MUST_EXIST) { if (!empty($GLOBALS["__middag_test_throw_context_instance"])) { throw new \moodle_exception("invalidcontext"); } if (in_array((int) $id, $GLOBALS["__middag_test_context_course_throw_ids"] ?? [], true)) { throw new \moodle_exception("invalidcontext"); } if (in_array((int) $id, $GLOBALS["__middag_test_context_missing_ids"] ?? [], true)) { throw new \dml_missing_record_exception("invalidrecord"); } return new self((int) $id); }
        }');
    }
}

// --- Error page and login URL (MoodleExceptionRenderer HTML branch) ---

if (!function_exists('get_exception_info')) {
    function get_exception_info($ex): stdClass
    {
        return (object) [
            'message' => $ex->getMessage(),
            'errorcode' => $ex instanceof moodle_exception ? $ex->errorcode : 'generalexceptionmessage',
            'moreinfourl' => '',
            'link' => '',
            'backtrace' => null,
            'debuginfo' => $ex instanceof moodle_exception ? $ex->debuginfo : null,
        ];
    }
}

if (!function_exists('get_login_url')) {
    function get_login_url(): string
    {
        return $GLOBALS['__middag_test_login_url'] ?? 'https://moodle.test/login/index.php';
    }
}

if (!function_exists('qualified_me')) {
    function qualified_me(): string
    {
        return $GLOBALS['__middag_test_qualified_me'] ?? 'https://moodle.test/local/example/index.php/x';
    }
}
