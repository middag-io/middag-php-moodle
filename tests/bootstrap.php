<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use core\exception\moodle_exception;
use Middag\Framework\Bus\Contract\UserContextResolverInterface;

/*
 * PHPUnit bootstrap for middag-io/moodle tests.
 *
 * Provides minimal Moodle function stubs that allow testing adapter classes
 * without a full Moodle runtime. Tests control return values via $GLOBALS.
 */

// Neutralize ambient environment hints so Environment resolution is driven
// solely by each test's explicit $CFG signals (Environment::detectHostEnvironment).
// getEnvironment() reads MIDDAG_ENV/APP_ENV (resolution step 2) ABOVE the
// $CFG-based host hook (step 3); a container/CI MIDDAG_ENV=development would
// otherwise override the tests' intended environment and break the
// production-mode cache-path assertions (FacadeLoader / EventSupport).
putenv('MIDDAG_ENV');
putenv('APP_ENV');
unset($_ENV['MIDDAG_ENV'], $_ENV['APP_ENV'], $_SERVER['MIDDAG_ENV'], $_SERVER['APP_ENV']);

// Moodle constants required by source code
if (!defined('MOODLE_INTERNAL')) {
    define('MOODLE_INTERNAL', true);
}
if (!defined('IGNORE_MISSING')) {
    define('IGNORE_MISSING', 0);
}
if (!defined('IGNORE_MULTIPLE')) {
    define('IGNORE_MULTIPLE', 1);
}
if (!defined('MUST_EXIST')) {
    define('MUST_EXIST', 2);
}
if (!defined('SITEID')) {
    define('SITEID', 1);
}

if (!defined('CONTEXT_USER')) {
    define('CONTEXT_USER', 30);
}

if (!defined('AUTH_PASSWORD_NOT_CACHED')) {
    define('AUTH_PASSWORD_NOT_CACHED', 'not cached');
}

// Stub: get_config() — reads from $GLOBALS['__middag_test_config']
if (!function_exists('get_config')) {
    function get_config(string $plugin, ?string $name = null): mixed
    {
        if ($name === null) {
            return (object) ($GLOBALS['__middag_test_config'] ?? []);
        }

        return $GLOBALS['__middag_test_config'][$name] ?? false;
    }
}

if (!function_exists('set_config')) {
    function set_config(string $name, mixed $value, string $plugin = ''): bool
    {
        if (isset($GLOBALS['__middag_test_set_config_fails'])) {
            throw new RuntimeException('Error writing to database');
        }

        $GLOBALS['__middag_test_config'][$name] = $value;

        return true;
    }
}

if (!function_exists('unset_config')) {
    function unset_config(string $name, string $plugin = ''): bool
    {
        unset($GLOBALS['__middag_test_config'][$name]);

        return true;
    }
}

// Stub: get_plugins_with_function() — reads from $GLOBALS['__middag_test_plugin_functions']
if (!function_exists('get_plugins_with_function')) {
    function get_plugins_with_function(string $function, string $file = 'lib.php', bool $include = true): array
    {
        $GLOBALS['__middag_test_plugin_function_requests'][] = [$function, $file];
        $registry = $GLOBALS['__middag_test_plugin_functions'] ?? [];

        return $registry[$function] ?? [];
    }
}

// Stub: get_string() — delegates to $GLOBALS['__middag_test_get_string'] when
// set (a Closure receiving ($identifier, $component, $a); may throw to emulate
// Moodle's missing-string coding_exception), else echoes a deterministic
// "[component/identifier]" marker.
if (!function_exists('get_string')) {
    function get_string(string $identifier, string $component = '', mixed $a = null, bool $lazyload = false): string
    {
        $handler = $GLOBALS['__middag_test_get_string'] ?? null;
        if ($handler instanceof Closure) {
            return $handler($identifier, $component, $a);
        }

        return sprintf('[%s/%s]', $component, $identifier);
    }
}

// Stub: core_string_manager — the interface LangSupport::stringExists() checks
// via instanceof before calling string_exists(). The translator also reads
// load_component_strings() and get_string() with a language, so the stub
// declares those three.
if (!interface_exists('core_string_manager', false)) {
    eval('interface core_string_manager { public function string_exists($identifier, $component): bool; public function get_string($identifier, $component = "", $a = null, $lang = null); public function load_component_strings($component, $lang, $disablecache = false, $disablelocal = false); }');
}

// Stub: get_string_manager()->string_exists() — delegates to
// $GLOBALS['__middag_test_string_exists'] when set (a Closure receiving
// ($identifier, $component); may throw), else reports false. Implements
// core_string_manager so the LangSupport instanceof gate passes.
if (!function_exists('get_string_manager')) {
    function get_string_manager(bool $forcereload = false): ?core_string_manager
    {
        if (!empty($GLOBALS['__middag_test_string_manager_invalid'])) {
            return null;
        }

        return new class implements core_string_manager {
            public function string_exists($identifier, $component): bool
            {
                $handler = $GLOBALS['__middag_test_string_exists'] ?? null;
                if ($handler instanceof Closure) {
                    return (bool) $handler($identifier, $component);
                }

                return false;
            }

            // The catalogue of a component in a language, from
            // $GLOBALS['__middag_test_strings'][$lang][$component] (id => text).
            public function load_component_strings($component, $lang, $disablecache = false, $disablelocal = false)
            {
                $GLOBALS['__middag_test_string_loads'][] = [$component, $lang];

                return $GLOBALS['__middag_test_strings'][$lang][$component] ?? [];
            }

            // The string manager's own get_string(): it takes a language, and
            // records the call. A missing string echoes [[id]] like Moodle.
            public function get_string($identifier, $component = '', $a = null, $lang = null)
            {
                $GLOBALS['__middag_test_manager_get_string'][] = [$identifier, $component, $a, $lang];

                return $GLOBALS['__middag_test_strings'][$lang ?? 'en'][$component][$identifier] ?? '[[' . $identifier . ']]';
            }
        };
    }
}

// Stub: make_request_directory() — a new directory under the request
// directory, $CFG->localrequestdir (Moodle's default: sys_get_temp_dir() . '/requestdir').
if (!function_exists('make_request_directory')) {
    function make_request_directory(bool $exceptiononerror = true): false|string
    {
        global $CFG;

        $directory = rtrim((string) ($CFG->localrequestdir ?? sys_get_temp_dir() . '/requestdir'), '/') . '/' . bin2hex(random_bytes(6));

        return mkdir($directory, 0o777, true) ? $directory : false;
    }
}

// Stub: email_to_user() — records calls in $GLOBALS['__middag_test_emails'];
// return value controlled via $GLOBALS['__middag_test_email_result'] (default true)
// or call by call through the list $GLOBALS['__middag_test_email_results']
if (!function_exists('email_to_user')) {
    function email_to_user(object $user, $from, string $subject, string $messagetext, string $messagehtml = '', $attachment = '', $attachname = '', bool $usetrueaddress = true, $replyto = '', $replytoname = '', int $wordwrapwidth = 79): bool
    {
        $GLOBALS['__middag_test_emails'][] = [
            'to' => $user,
            'from' => $from,
            'subject' => $subject,
            'text' => $messagetext,
            'html' => $messagehtml,
            'attachment' => $attachment,
            'attachmentcontent' => is_string($attachment) && $attachment !== '' && is_file($attachment) ? file_get_contents($attachment) : null,
            'attachname' => $attachname,
            'replyto' => $replyto,
            'replytoname' => $replytoname,
        ];

        // A list in __middag_test_email_results answers call by call.
        if (!empty($GLOBALS['__middag_test_email_results'])) {
            return array_shift($GLOBALS['__middag_test_email_results']);
        }

        return $GLOBALS['__middag_test_email_result'] ?? true;
    }
}

// Stub: core\user::get_noreply_user() — deliverable pseudo-user template
// (Moodle 4.5+ namespaced class; global core_user aliased for legacy callers).
// create_user()/update_user() mirror the Moodle 5.3+ user API (MDL-82650) and
// record into their own globals, apart from the legacy user_create_user() /
// user_update_user() stubs, so a test can tell which path ran.
if (!class_exists('core\user', false)) {
    eval('namespace core; class user { public const NOREPLY_USER = -10; public static function get_noreply_user(): \stdClass { if (isset($GLOBALS["__middag_test_noreply_user"])) { return clone $GLOBALS["__middag_test_noreply_user"]; } $u = new \stdClass(); $u->id = -99; $u->email = "noreply@example.test"; $u->firstname = "No reply"; $u->lastname = ""; $u->maildisplay = 1; $u->emailstop = 0; $u->deleted = 0; $u->auth = "manual"; $u->mailformat = 1; return $u; } public static function get_user($userid, $fields = "*", $strictness = \IGNORE_MISSING) { if (in_array((int) $userid, $GLOBALS["__middag_test_missing_users"] ?? [], true)) { return false; } return $GLOBALS["__middag_test_user_record"] ?? (object) ["id" => (int) $userid]; } public static function require_active_user($user, $checksuspended = false, $checknologin = false): void { if (in_array((int) $user->id, $GLOBALS["__middag_test_inactive_users"] ?? [], true)) { throw new \RuntimeException("usernotactive"); } if ($checksuspended && !empty($user->suspended)) { throw new \RuntimeException("suspended"); } if ($checknologin && ($user->auth ?? "") === "nologin") { throw new \RuntimeException("suspended"); } } public static function get_user_by_email($email, $fields = "*", $mnethostid = null, $strictness = \IGNORE_MISSING) { return $GLOBALS["__middag_test_user_by_email"] ?? false; } public static function get_user_by_username($username, $fields = "*", $mnethostid = null, $strictness = \IGNORE_MISSING) { return $GLOBALS["__middag_test_user_by_username"] ?? false; } public static function create_user(\stdClass $user, bool $updatepassword = true, bool $triggerevent = true): int { $GLOBALS["__middag_test_core_created_user"] = [$user, $updatepassword, $triggerevent]; return $GLOBALS["__middag_test_new_user_id"] ?? 1; } public static function update_user(\stdClass $user, bool $updatepassword = true, bool $triggerevent = true): void { $GLOBALS["__middag_test_core_updated_user"] = [$user, $updatepassword, $triggerevent]; } }');
}
if (!class_exists('core_user', false)) {
    class_alias('core\user', 'core_user');
}

// Stub: core\url (Moodle's URL class — implements __toString as Stringable).
// Throws moodle_exception on construction when $GLOBALS['__middag_test_throw_moodle_url']
// is set, so UrlSupport's MUST_EXIST rethrow / IGNORE_MISSING fallback branches are reachable.
if (!class_exists('core\url', false)) {
    eval('namespace core; class url implements \Stringable { public array $params; public function __construct(public string $url = "", array $params = [], public ?string $anchor = null) { if (!empty($GLOBALS["__middag_test_throw_moodle_url"])) { $GLOBALS["__middag_test_throw_moodle_url"] = ((int) $GLOBALS["__middag_test_throw_moodle_url"]) - 1; throw new \core\exception\moodle_exception("invalidurl"); } $this->params = $params; } public function __toString(): string { return $this->url; } public function out(bool $escaped = true): string { return $this->url; } public function out_as_local_url(bool $escaped = true): string { $root = $GLOBALS["CFG"]->wwwroot ?? ""; return $root !== "" && str_starts_with($this->url, $root) ? substr($this->url, \strlen($root)) : $this->url; } public function set_anchor(?string $anchor): void { $this->anchor = $anchor; } public static function make_draftfile_url($draftid, $pathname, $filename, $forcedownload = false): self { return new self("https://moodle.test/draftfile.php/5/user/draft/" . $draftid . $pathname . $filename); } }');
}
if (!class_exists('moodle_url', false)) {
    class_alias('core\url', 'moodle_url');
}

// Stub: core\task\adhoc_task (base class for Moodle adhoc tasks). It keeps the
// raw custom data string like Moodle does, and the id and next run time the queue
// transport reads and sets.
if (!class_exists('core\task\adhoc_task', false)) {
    eval('namespace core\task; abstract class adhoc_task { private $attempts = 12; public function set_attempts_available(?int $attempts): void { $this->attempts = $attempts; } public function get_attempts_available(): ?int { return $this->attempts; } private $faildelay = 0; public function set_fail_delay($delay) { $this->faildelay = (int) $delay; } public function get_fail_delay() { return $this->faildelay; }  private $customdata = null; private $userid = null; private $component = null; private $id = null; private $nextruntime = null; public function set_custom_data($customdata): void { $this->customdata = json_encode($customdata); } public function get_custom_data() { return $this->customdata === null ? null : json_decode($this->customdata); } public function set_custom_data_as_string($customdata): void { $this->customdata = $customdata; } public function get_custom_data_as_string() { return $this->customdata; } public function set_userid($userid): void { $this->userid = $userid; } public function get_userid() { return $this->userid; } public function set_component($component): void { $this->component = $component; } public function get_component() { return $this->component; } public function set_id($id): void { $this->id = $id; } public function get_id() { return $this->id; } public function set_next_run_time($nextruntime): void { $this->nextruntime = $nextruntime; } public function get_next_run_time() { return $this->nextruntime; } public function get_lock() { return $this->lock ?? new class { public function release() { $GLOBALS[\'__middag_test_task_released\'] = true; return true; } }; } public $lock = null; public function release_concurrency_lock() { $GLOBALS[\'__middag_test_concurrency_released\'] = true; } }');
}

// Stub: core\component — get_component_directory() returns the path from
// $GLOBALS['__middag_test_component_dir'] (null when unset, mirroring an
// unknown/uninstalled component). get_plugin_types()/get_plugin_list() drive
// EventSupport::loadPluginEvents(): they read $GLOBALS['__middag_test_plugin_types']
// (type => dir map) and $GLOBALS['__middag_test_plugin_list'][$type] (plugin => dir
// map), both defaulting to [] so loadPluginEvents() is a no-op unless a test
// registers plugin fixtures. moodle-stubs provide these for PHPStan only; they
// are not autoloadable at runtime, so tests need a behavioral stand-in.
if (!class_exists('core\component', false)) {
    eval('namespace core; class component { public static function get_component_directory($component) { return $GLOBALS["__middag_test_component_dirs"][$component] ?? $GLOBALS["__middag_test_component_dir"] ?? null; } public static function get_plugin_types() { return $GLOBALS["__middag_test_plugin_types"] ?? []; } public static function get_plugin_list($type) { return $GLOBALS["__middag_test_plugin_list"][$type] ?? []; } }');
}

// Stub: core_table\sql_table — parent of Table\UsersTable. Real class extends
// flexible_table; the adapter only calls parent::__construct($uniqueid), so the
// stand-in exposes that single constructor.
if (!class_exists('core_table\sql_table', false)) {
    eval('namespace core_table; class sql_table { public function __construct(public $uniqueid = null) {} }');
}

// Stub: core_table\local\filter\filterset — parent of Table\UsersFilterset
// (an otherwise-empty abstract subclass). Minimal stand-in for extension.
if (!class_exists('core_table\local\filter\filterset', false)) {
    eval('namespace core_table\local\filter; abstract class filterset {}');
}

// Stub: core\context — type of the $context arg on Table\UsersTable and the
// canonical instance_by_id() entry used by ContextSupport::instanceById().
// Real class is abstract (extends stdClass, IteratorAggregate); tests only
// need an instantiable stand-in of the right type.
if (!class_exists('core\context', false)) {
    // Real Moodle: `abstract class core\context extends stdClass`. Extending
    // stdClass here keeps the stub faithful and lets it satisfy the
    // array|stdClass contract of AbstractMoodleEntity::fromRecord() (exercised
    // by Domain\Context\Context::fromContext()).
    eval('namespace core; class context extends \stdClass {
        public function __construct(public int $id = 0) {}
        public static function instance_by_id($id, $strictness = \MUST_EXIST) { return new self((int) $id); }
    }');
}

// Moodle debug + SQL param constants (from lib/setuplib.php / lib/dml). Real
// Moodle values; moodle-stubs declare them for PHPStan only. MoodleLogger's
// LEVEL_MAP resolves these lazily on first log() call, so they must exist.
if (!defined('DEBUG_NONE')) {
    define('DEBUG_NONE', 0);
}
if (!defined('DEBUG_MINIMAL')) {
    define('DEBUG_MINIMAL', 5);
}
if (!defined('DEBUG_NORMAL')) {
    define('DEBUG_NORMAL', 15);
}
if (!defined('DEBUG_DEVELOPER')) {
    define('DEBUG_DEVELOPER', 38911);
}
if (!defined('SQL_PARAMS_NAMED')) {
    define('SQL_PARAMS_NAMED', 2);
}
if (!defined('SQL_PARAMS_QM')) {
    define('SQL_PARAMS_QM', 1);
}

// Moodle PARAM_* cleaning constants (from lib/moodlelib). Real string values;
// MformFieldMapper tags each element's setType() with one of these.
foreach ([
    'PARAM_TEXT' => 'text', 'PARAM_RAW' => 'raw', 'PARAM_EMAIL' => 'email',
    'PARAM_URL' => 'url', 'PARAM_INT' => 'int', 'PARAM_FLOAT' => 'float',
    'PARAM_ALPHANUMEXT' => 'alphanumext', 'PARAM_BOOL' => 'bool',
] as $paramConst => $paramValue) {
    if (!defined($paramConst)) {
        define($paramConst, $paramValue);
    }
}

// Stub: debugging() — records calls in $GLOBALS['__middag_test_debugging'].
// Answers like Moodle's: true when the site debug level
// ($GLOBALS['__middag_test_debug_level'], default: everything) is -1 or
// reaches the level asked for, or when the current user's id is listed in
// $GLOBALS['__middag_test_debugusers'] (the `debugusers` setting).
if (!function_exists('debugging')) {
    function debugging(string $message = '', ?int $level = null, ?array $backtrace = null): bool
    {
        $GLOBALS['__middag_test_debugging'][] = ['message' => $message, 'level' => $level];

        $siteLevel = $GLOBALS['__middag_test_debug_level'] ?? null;

        if ($siteLevel === null || $siteLevel === -1 || $siteLevel >= ($level ?? DEBUG_NORMAL)) {
            return true;
        }

        global $USER;

        return isset($USER->id) && \in_array((int) $USER->id, $GLOBALS['__middag_test_debugusers'] ?? [], true);
    }
}

// Stub: getremoteaddr() — returns $GLOBALS['__middag_test_remoteaddr'] (default '').
if (!function_exists('getremoteaddr')) {
    function getremoteaddr(string $default = '', bool $skipvalidation = false): string
    {
        return $GLOBALS['__middag_test_remoteaddr'] ?? $default;
    }
}

// Stub: sesskey() — returns $GLOBALS['__middag_test_sesskey'] (default 'sesskeytest'),
// so Sesskey::fromCurrent() can be exercised without a Moodle session.
if (!function_exists('sesskey')) {
    // Return type mirrors real Moodle: sesskey() yields false when
    // $_SESSION['USER'] is not set yet (early bootstrap / CLI / webservice).
    function sesskey(): false|string
    {
        return $GLOBALS['__middag_test_sesskey'] ?? 'sesskeytest';
    }
}

// Stub: moodle_exception + core\exception\coding_exception hierarchy. moodle-stubs
// declare these for PHPStan only. SqlGenerator throws coding_exception on bad input.
if (!class_exists('moodle_exception', false)) {
    // Mirrors Moodle's 5-arg constructor ($errorcode, $module, $link, $a,
    // $debuginfo) and its public properties, so get_exception_info() can read
    // the error code and the debug info as Moodle does.
    eval('class moodle_exception extends \Exception { public $errorcode; public $module; public $link; public $a; public $debuginfo; public function __construct($errorcode = "", $module = "", $link = "", $a = null, $debuginfo = null) { $this->errorcode = (string) $errorcode; $this->module = (string) $module; $this->link = (string) $link; $this->a = $a; $this->debuginfo = $debuginfo; parent::__construct((string) $errorcode); } }');
}
// Stub: Moodle's webservice class (webservice/lib.php). Token authentication is
// driven per test through webservice::$handler; with none set it refuses.
if (!class_exists('webservice', false)) {
    eval('class webservice { public static ?\Closure $handler = null; public function authenticate_user($token) { if (self::$handler === null) { throw new \moodle_exception("invalidtoken"); } return (self::$handler)($token); } }');
}
if (!class_exists('core\exception\coding_exception', false)) {
    eval('namespace core\exception; class coding_exception extends \moodle_exception {}');
}
if (!class_exists('coding_exception', false)) {
    class_alias('core\exception\coding_exception', 'coding_exception');
}

// Stub: moodle_transaction — the delegated-transaction handle returned by
// moodle_database::start_delegated_transaction(). Tests subclass it to record
// commit/rollback or to emulate Moodle's rollback-always-throws behaviour.
if (!class_exists('moodle_transaction', false)) {
    eval('class moodle_transaction { public bool $committed = false; public $rolledback = null; public function allow_commit() { $this->committed = true; } public function rollback($e) { $this->rolledback = $e; } }');
}

// Stub: moodle_recordset — the unbuffered cursor returned by get_recordset_sql().
// Iterates a fixed row set and tracks close() so the adapter\'s finally can be
// asserted.
if (!class_exists('moodle_recordset', false)) {
    eval('class moodle_recordset implements \Iterator { public bool $closed = false; private array $rows; private int $i = 0; public function __construct(array $rows = []) { $this->rows = array_values($rows); } public function current(): mixed { return $this->rows[$this->i]; } public function key(): mixed { return $this->i; } public function next(): void { ++$this->i; } public function rewind(): void { $this->i = 0; } public function valid(): bool { return isset($this->rows[$this->i]); } public function close(): void { $this->closed = true; } }');
}

// Stub: moodle_database — the DML gateway (global $DB). Concrete stand-in whose
// query helpers return deterministic strings and whose DML methods return benign
// defaults; tests subclass or mock (createMock) to control returns. Signatures
// mirror moodle-stubs.
if (!class_exists('moodle_database', false)) {
    eval('class moodle_database {
        public function get_dbfamily() { return "mysql"; }
        public function count_records($table, ?array $conditions = null) { return 0; }
        public function get_indexes($table) { return []; }
        public function get_columns($table, $usecache = true): array { return []; }
        public function count_records_sql($sql, ?array $params = null) { return 0; }
        public function record_exists($table, array $conditions) { return false; }
        public function get_field($table, $return, array $conditions, $strictness = 0) { return false; }
        public function get_records_select($table, $select, ?array $params = null, $sort = "", $fields = "*", $limitfrom = 0, $limitnum = 0) { return []; }
        public function set_field($table, $newfield, $newvalue, ?array $conditions = null) { return true; }
        public function get_in_or_equal($items, $type = SQL_PARAMS_NAMED, $prefix = "param", $equal = true, $onemptyitems = false) { $items = (array) $items; $params = []; $names = []; $i = 0; foreach ($items as $v) { $k = $prefix . (++$i); $params[$k] = $v; $names[] = ":" . $k; } $op = $equal ? "IN" : "NOT IN"; return [$op . " (" . implode(", ", $names) . ")", $params]; }
        public function sql_compare_text($fieldname, $numchars = 32) { return "CAST(" . $fieldname . " AS TEXT)"; }
        public function sql_like($fieldname, $param, $casesensitive = true, $accentsensitive = true, $notlike = false, $escapechar = "\\\") { return $fieldname . ($notlike ? " NOT LIKE " : " LIKE ") . $param; }
        public function sql_like_escape($text, $escapechar = "\\\") { return $text; }
        public function execute($sql, ?array $params = null) { return true; }
        public function get_record_sql($sql, ?array $params = null, $strictness = 0) { return false; }
        public function get_field_sql($sql, ?array $params = null, $strictness = 0) { return false; }
        public function get_records_sql($sql, ?array $params = null, $limitfrom = 0, $limitnum = 0) { return []; }
        public function get_record($table, ?array $conditions = null, $fields = "*", $strictness = 0) { return false; }
        public function get_records($table, ?array $conditions = null, $sort = "", $fields = "*", $limitfrom = 0, $limitnum = 0) { return []; }
        public function get_recordset_sql($sql, ?array $params = null, $limitfrom = 0, $limitnum = 0) { return new \moodle_recordset(); }
        public function insert_record($table, $dataobject, $returnid = true, $bulk = false) { return 1; }
        public function update_record($table, $dataobject, $bulk = false) { return true; }
        public function delete_records($table, ?array $conditions = null) { return true; }
        public function start_delegated_transaction() { return new \moodle_transaction(); }
        public function rollback_delegated_transaction($transaction, $e) {}
        public function is_transaction_started() { return false; }
        public function force_transaction_rollback() {}
        public function export_dbconfig() { return new \stdClass(); }
    }');
}

// Stub: core\context alias for the global \context deprecated name (Moodle's
// privacy contract types the arg as global \context; the adapter passes a
// core\context, class-aliased so the two are the same runtime type).
if (!class_exists('context', false)) {
    class_alias('core\context', 'context');
}

// Stub: core_privacy Privacy Subsystem surface. moodle-stubs declare these for
// PHPStan only. collection records add_database_table() calls; the contextlist
// classes and provider interfaces are minimal stand-ins for PrivacyProvider.
if (!class_exists('core_privacy\local\metadata\collection', false)) {
    eval('namespace core_privacy\local\metadata; class collection { public array $tables = []; public function __construct(public $component = null) {} public function add_database_table($name, array $privacyfields, $summary = "") { $this->tables[$name] = ["fields" => $privacyfields, "summary" => $summary]; return $this; } }');
}
if (!interface_exists('core_privacy\local\metadata\provider', false)) {
    eval('namespace core_privacy\local\metadata; interface provider {}');
}
if (!class_exists('core_privacy\local\request\writer', false)) {
    eval('namespace core_privacy\local\request; class writer { public function __construct(private int $id) {} public static function with_context($context): self { return new self((int) ($context->instanceid ?? 0)); } public function export_data(array $subcontext, object $data): self { $GLOBALS["__middag_test_privacy_data"][$this->id . "/" . implode("/", $subcontext)] = $data->items; return $this; } public function export_custom_file(array $subcontext, $name, $content): self { $GLOBALS["__middag_test_privacy_files"][$this->id . "/" . implode("/", $subcontext) . "/" . $name] = $content; return $this; } }');
}

if (!class_exists('core_privacy\local\request\contextlist', false)) {
    eval('namespace core_privacy\local\request; class contextlist { public array $userContexts = []; public function add_user_context(int $userid) { $this->userContexts[] = $userid; return $this; } }');
}
if (!class_exists('core_privacy\local\request\approved_contextlist', false)) {
    eval('namespace core_privacy\local\request; class approved_contextlist { public function __construct(public array $contexts = [], public int $userid = 0) {} public function get_contexts(): array { return $this->contexts; } public function get_user(): object { return (object) ["id" => $this->userid]; } }');
}
if (!class_exists('core_privacy\local\request\userlist', false)) {
    eval('namespace core_privacy\local\request; class userlist { public array $added = []; public ?object $context = null; public function get_context(): object { return $this->context ?? (object) []; } public function add_user(int $userid): void { $this->added[] = $userid; } }');
}
if (!class_exists('core_privacy\local\request\approved_userlist', false)) {
    eval('namespace core_privacy\local\request; class approved_userlist { public array $userids = []; public ?object $context = null; public function get_context(): object { return $this->context ?? (object) []; } public function get_userids(): array { return $this->userids; } }');
}
if (!interface_exists('core_privacy\local\request\plugin\provider', false)) {
    eval('namespace core_privacy\local\request\plugin; interface provider {}');
}

// Stub: core\exception\moodle_exception (namespaced sibling of the global one).
if (!class_exists('core\exception\moodle_exception', false)) {
    eval('namespace core\exception; class moodle_exception extends \moodle_exception {}');
}

// Stub: core\exception access refusals (moodle_exception subclasses).
if (!class_exists('core\exception\required_capability_exception', false)) {
    eval('namespace core\exception; class required_capability_exception extends moodle_exception {}');
}
if (!class_exists('core\exception\require_login_exception', false)) {
    eval('namespace core\exception; class require_login_exception extends moodle_exception {}');
}

// Stub: has_capability() — controlled via $GLOBALS['__middag_test_has_capability']
// (default true). Throws a moodle_exception when $GLOBALS['__middag_test_throw_has_capability']
// is set, so CapabilitySupport's catch/trace branch is reachable.
// CapabilitySupport wraps it for the Output/NavbarService checks. The last
// capability asked is kept in $GLOBALS['__middag_test_last_capability'], and
// each capability with the class and id of its context in
// $GLOBALS['__middag_test_capability_contexts'].
// Moodle's DML read failure, thrown by get_field_sql() and friends.
if (!class_exists('dml_exception')) {
    eval('class dml_exception extends \moodle_exception {}');
}
if (!class_exists('dml_write_exception')) {
    eval('class dml_write_exception extends \dml_exception { public $error = null; }');
}
if (!class_exists('ddl_exception')) {
    eval('class ddl_exception extends \moodle_exception {}');
}
if (!class_exists('ddl_change_structure_exception')) {
    eval('class ddl_change_structure_exception extends \ddl_exception {}');
}
if (!class_exists('dml_read_exception')) {
    eval('class dml_read_exception extends \dml_exception {}');
}

if (!function_exists('has_capability')) {
    function has_capability($capability, $context, $user = null, $doanything = true): bool
    {
        $GLOBALS['__middag_test_last_capability'] = $capability;
        $GLOBALS['__middag_test_capabilities_asked'][] = $capability;
        $GLOBALS['__middag_test_capability_contexts'][] = [$capability, is_object($context) ? $context::class : null, $context->id ?? null];

        if (!empty($GLOBALS['__middag_test_throw_has_capability'])) {
            throw new moodle_exception('nopermissions');
        }

        $granted = $GLOBALS['__middag_test_has_capability'] ?? true;

        // A list grants exactly the capabilities it names.
        return is_array($granted) ? in_array($capability, $granted, true) : (bool) $granted;
    }
}

// Stub: get_capability_info() — the definition of a capability, or null when no
// plugin defines it. Every capability is defined except the names listed in
// $GLOBALS['__middag_test_undefined_capabilities']. The $showdebug flag of each
// call is recorded in $GLOBALS['__middag_test_capability_info_showdebug'].
if (!function_exists('get_capability_info')) {
    function get_capability_info(string $capabilityname, bool $showdebug = true): ?stdClass
    {
        $GLOBALS['__middag_test_capability_info_showdebug'][] = $showdebug;

        if (in_array($capabilityname, $GLOBALS['__middag_test_undefined_capabilities'] ?? [], true)) {
            return null;
        }

        return (object) ['name' => $capabilityname, 'captype' => 'read', 'contextlevel' => 10];
    }
}

// Stub: core\context\system::instance() — the site context. Returns a core\context
// stand-in (SITEID) for capability checks.
if (!class_exists('core\context\system', false)) {
    eval('namespace core\context; class system extends \core\context { public static function instance() { return new \core\context(\SITEID); } }');
}

// Stub: navigation_node. TYPE_CUSTOM is consumed by MoodleView; require_admin_tree()
// is a no-op admin-nav bootstrap hook driven by PageSupport::adminLoadNavigation().
if (!class_exists('navigation_node', false)) {
    eval('class navigation_node { const TYPE_CUSTOM = 50; public static function require_admin_tree() {} }');
}

// Stub: core\output rendering surface. moodle-stubs declare these for PHPStan
// only. plugin_renderer_base/renderer_base/renderable/templatable are minimal
// stand-ins; html_writer exposes the static helpers the Support layer wraps.
if (!class_exists('core\output\renderer_base', false)) {
    eval('namespace core\output; class renderer_base {}');
}
if (!class_exists('core\output\plugin_renderer_base', false)) {
    eval('namespace core\output; abstract class plugin_renderer_base extends renderer_base {}');
}
if (!interface_exists('core\output\renderable', false)) {
    eval('namespace core\output; interface renderable {}');
}
if (!interface_exists('core\output\templatable', false)) {
    eval('namespace core\output; interface templatable {}');
}
if (!class_exists('core\output\html_writer', false)) {
    eval('namespace core\output; class html_writer {
        private static int $idseq = 0;
        public static function random_id($prefix = "") { return $prefix . "auto" . (++self::$idseq); }
        public static function attributes(?array $attributes = null) { $out = ""; foreach ((array) $attributes as $k => $v) { $out .= " " . $k . "=\"" . $v . "\""; } return $out; }
        public static function link($url, $text = "", ?array $attributes = null) { return "<a href=\"" . $url . "\"" . self::attributes($attributes) . ">" . $text . "</a>"; }
        public static function tag($tagname, $contents, ?array $attributes = null) { return "<" . $tagname . self::attributes($attributes) . ">" . $contents . "</" . $tagname . ">"; }
        public static function start_tag($tagname, ?array $attributes = null) { return "<" . $tagname . self::attributes($attributes) . ">"; }
        public static function end_tag($tagname) { return "</" . $tagname . ">"; }
        public static function empty_tag($tagname, ?array $attributes = null) { return "<" . $tagname . self::attributes($attributes) . " />"; }
        public static function nonempty_tag($tagname, $contents, ?array $attributes = null) { if ((string) $contents === "") { return ""; } return self::tag($tagname, $contents, $attributes); }
        public static function attribute($name, $value) { return $name . "=\"" . $value . "\""; }
        public static function img($src, $alt, ?array $attributes = null) { $attributes = (array) $attributes; $attributes["src"] = $src; $attributes["alt"] = $alt; return self::empty_tag("img", $attributes); }
        public static function checkbox($name, $value, $checked = true, $label = "", ?array $attributes = null, ?array $labelattributes = null) { return self::empty_tag("input", ["type" => "checkbox", "name" => $name, "value" => $value]) . $label; }
        public static function select_yes_no($name, $selected = true, ?array $attributes = null) { return self::select(["1" => "Yes", "0" => "No"], $name, $selected ? "1" : "0"); }
        public static function select(array $options, $name, $selected = "", $nothing = ["" => "choosedots"], ?array $attributes = null, array $disabled = []) { $out = self::start_tag("select", ["name" => $name]); foreach ($options as $v => $label) { $out .= self::tag("option", $label, ["value" => $v]); } return $out . self::end_tag("select"); }
        public static function select_time($type, $name, $currenttime = 0, $step = 5, ?array $attributes = null, $timezone = 99) { return self::select([], $name); }
        public static function alist(array $items, ?array $attributes = null, $tag = "ul") { $out = self::start_tag($tag, $attributes); foreach ($items as $item) { $out .= self::tag("li", $item); } return $out . self::end_tag($tag); }
        public static function input_hidden_params($url, ?array $exclude = null) { return ""; }
        public static function script($jscode, $url = null) { return self::tag("script", $jscode); }
        public static function table($table) { return "<table></table>"; }
        public static function label($text, $for, $colonize = true, array $attributes = []) { $attributes["for"] = $for; return self::tag("label", $text, $attributes); }
        public static function div($content, $class = "", ?array $attributes = null) { $attributes = (array) $attributes; if ($class !== "") { $attributes["class"] = $class; } return self::tag("div", $content, $attributes); }
        public static function start_div($class = "", ?array $attributes = null) { $attributes = (array) $attributes; if ($class !== "") { $attributes["class"] = $class; } return self::start_tag("div", $attributes); }
        public static function end_div() { return self::end_tag("div"); }
        public static function span($content, $class = "", ?array $attributes = null) { $attributes = (array) $attributes; if ($class !== "") { $attributes["class"] = $class; } return self::tag("span", $content, $attributes); }
        public static function start_span($class = "", ?array $attributes = null) { $attributes = (array) $attributes; if ($class !== "") { $attributes["class"] = $class; } return self::start_tag("span", $attributes); }
        public static function end_span() { return self::end_tag("span"); }
    }');
}

// XMLDB DDL constants (from lib/xmldb). XmldbSchemaAdapter maps descriptor
// strings onto these; real Moodle values are not load-bearing for the adapter,
// so distinct sentinels suffice.
foreach ([
    'XMLDB_TYPE_INTEGER' => 1, 'XMLDB_TYPE_NUMBER' => 2, 'XMLDB_TYPE_FLOAT' => 3,
    'XMLDB_TYPE_CHAR' => 4, 'XMLDB_TYPE_TEXT' => 5, 'XMLDB_TYPE_BINARY' => 6,
    'XMLDB_KEY_PRIMARY' => 1, 'XMLDB_KEY_UNIQUE' => 2, 'XMLDB_KEY_FOREIGN' => 3,
    // Moodle defines the index types as booleans (lib/xmldb/xmldb_constants.php).
    'XMLDB_INDEX_UNIQUE' => true, 'XMLDB_INDEX_NOTUNIQUE' => false,
    'XMLDB_NOTNULL' => 1, 'XMLDB_SEQUENCE' => 1,
] as $const => $value) {
    if (!defined($const)) {
        define($const, $value);
    }
}

// Stub: xmldb_table/xmldb_field/xmldb_index — XMLDB descriptor objects built by
// XmldbSchemaAdapter. Constructors accept the same positional args; builder
// methods are no-ops (the adapter only assembles them for database_manager).
if (!class_exists('xmldb_table', false)) {
    eval('class xmldb_table { public array $fields = []; public function __construct(public string $name = "") {} public function setComment($comment) {} public function add_field(...$args) { $this->fields[$args[0]] = [$args[1] ?? null, $args[2] ?? null]; } public array $keys = []; public function add_key(...$args) { $this->keys[] = $args; } public function add_index(...$args) {} }');
}
if (!class_exists('xmldb_field', false)) {
    eval('class xmldb_field { public function __construct(public string $name = "", ...$args) {} }');
}
if (!class_exists('xmldb_index', false)) {
    eval('class xmldb_index { public array $ctor_args; public function __construct(public string $name = "", ...$args) { $this->ctor_args = $args; } }');
}

// Stub: database_manager — the DDL executor. Concrete stand-in so tests can mock
// (createMock) the schema operations XmldbSchemaAdapter delegates to.
if (!class_exists('database_manager', false)) {
    eval('class database_manager { public function create_table($table) {} public function drop_table($table) {} public function add_field($table, $field) {} public function drop_field($table, $field) {} public function add_index($table, $index) {} public function drop_index($table, $index) {} public function table_exists($table) { return false; } public function field_exists($table, $field) { return false; } public function index_exists($table, $index) { return false; } }');
}

// Stub: admin_setting family. moodle-stubs declare these for PHPStan only. The
// Settings DSL builds native admin_setting_config* instances; a variadic base
// (capturing ctor args + set_updatedcallback) plus thin subclasses cover every
// type the DSL emits without a Moodle runtime.
if (!class_exists('admin_setting', false)) {
    eval('class admin_setting { public array $ctor_args; public $updated_callback = null; public function __construct(...$args) { $this->ctor_args = $args; } public function set_updatedcallback($callback) { $this->updated_callback = $callback; return true; } }');
}
foreach ([
    'admin_setting_configtext', 'admin_setting_configcheckbox', 'admin_setting_configselect',
    'admin_setting_configselect_autocomplete', 'admin_setting_configmultiselect',
    'admin_setting_configmulticheckbox', 'admin_setting_configtextarea',
    'admin_setting_confightmleditor', 'admin_setting_configcolourpicker',
    'admin_setting_configduration', 'admin_setting_configtime', 'admin_setting_configpasswordunmask',
    'admin_setting_configstoredfile', 'admin_setting_configfile', 'admin_setting_configdirectory',
    'admin_setting_configexecutable', 'admin_setting_configiplist', 'admin_setting_configportlist',
    'admin_setting_encryptedpassword', 'admin_setting_description', 'admin_setting_heading',
] as $adminSettingClass) {
    if (!class_exists($adminSettingClass, false)) {
        eval('class ' . $adminSettingClass . ' extends admin_setting {}');
    }
}

// Stub: admin_settingpage — the settings-page grouper. Records the settings added
// via add() so SettingsResolver output can be asserted.
if (!class_exists('admin_settingpage', false)) {
    eval('class admin_settingpage { public array $ctor_args; public array $settings = []; public function __construct(...$args) { $this->ctor_args = $args; } public function add($setting) { $this->settings[] = $setting; return true; } }');
}

// Auto-load per-area Support stubs. Each file guards its definitions with
// !function_exists / !class_exists so the files are order-independent and
// purely additive; this keeps parallel coverage work from colliding on a
// single shared bootstrap edit.
foreach (glob(__DIR__ . '/stubs/support/*.php') ?: [] as $supportStub) {
    require_once $supportStub;
}

// Auto-load per-area stubs for the non-Support coverage areas (Domain, Http,
// Runtime, Security, Statics, Shared, Definition, …). Same doctrine as the
// support stubs above: every definition is guarded with !function_exists /
// !class_exists, so the files are order-independent, purely additive, and a
// symbol is defined exactly once (first glob wins). This gives each area a
// collision-free home for its Moodle stand-ins instead of a shared edit here.
foreach (glob(__DIR__ . '/stubs/areas/*.php') ?: [] as $areaStub) {
    require_once $areaStub;
}

// Stub: core_external API (external_api + structure classes). moodle-stubs
// provide these for PHPStan only; classes extending external_api need a runtime
// stand-in. See tests/stubs/external-api-stubs.php for the rationale + limits.
require_once __DIR__ . '/stubs/external-api-stubs.php';

// Composer autoloader (loads moodle-stubs + framework deps)
require_once __DIR__ . '/../vendor/autoload.php';

// Post-autoload: framework interface stubs if not resolved by autoloader
if (!interface_exists(UserContextResolverInterface::class, false)) {
    require_once __DIR__ . '/stubs/framework-stubs.php';
}
