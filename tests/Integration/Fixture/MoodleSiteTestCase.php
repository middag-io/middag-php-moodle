<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use context_system;
use core\session\manager;
use core_external\util;
use core_user;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

/**
 * Base of the integration tests: each test starts and ends as the site admin, with the users and role it created removed.
 */
abstract class MoodleSiteTestCase extends TestCase
{
    /** @var list<int> */
    private array $createdUsers = [];

    /** @var list<int> */
    private array $createdRoles = [];

    /** @var array<int, string> */
    private array $passwords = [];

    /** @var array<string, false|string> the site settings a test changed, with their first value */
    private array $settings = [];

    protected function setUp(): void
    {
        manager::set_user(get_admin());
        $this->clearFixtureQueues();
    }

    protected function tearDown(): void
    {
        global $DB;

        $this->clearFixtureQueues();

        // Clean up as the admin: Moodle logs the deletions with a real user.
        manager::set_user(get_admin());

        foreach ($this->createdUsers as $id) {
            $user = $DB->get_record('user', ['id' => $id]);

            if ($user !== false) {
                delete_user($user);
            }
        }

        foreach ($this->createdRoles as $id) {
            delete_role($id);
        }

        $this->createdUsers = [];
        $this->createdRoles = [];

        foreach ($this->settings as $name => $value) {
            set_config($name, $value === false ? null : $value);
        }

        $this->settings = [];
    }

    /**
     * Turn on web services and the REST protocol until the test ends.
     */
    protected function enableWebServices(): void
    {
        $this->setSiteSetting('enablewebservices', '1');
        $this->setSiteSetting('webserviceprotocols', 'rest');
    }

    /**
     * A permanent token of the fixture plugin's own external service
     * (db/services.php), made by Moodle's token API.
     */
    protected function tokenFor(stdClass $user, string $component, int $validuntil = 0, string $iprestriction = ''): string
    {
        global $DB;

        $service = $DB->get_record('external_services', ['shortname' => FixtureComposition::tokenService($component)], '*', MUST_EXIST);

        return util::generate_token(EXTERNAL_TOKEN_PERMANENT, $service, (int) $user->id, context_system::instance(), $validuntil, $iprestriction);
    }

    /**
     * Change a core setting until the test ends.
     */
    protected function setSiteSetting(string $name, string $value): void
    {
        if (!array_key_exists($name, $this->settings)) {
            $this->settings[$name] = get_config('core', $name);
        }

        set_config($name, $value);
    }

    /**
     * Run Moodle's own adhoc task runner in a new process, as cron does, and
     * return its output.
     */
    protected static function runCron(): string
    {
        $command = [PHP_BINARY, self::moodleScript('adhoc_task.php'), '--execute'];
        $pipes = [];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        $status = proc_close($process);
        self::assertSame(0, $status, (string) $output);

        return (string) $output;
    }

    /**
     * The path of a script of Moodle: 5.1 and newer keep admin/cli/ outside
     * public/, next to config.php.
     */
    protected static function moodleScript(string $name): string
    {
        global $CFG;

        $script = $CFG->dirroot . '/admin/cli/' . $name;

        return is_file($script) ? $script : dirname($CFG->dirroot) . '/admin/cli/' . $name;
    }

    /**
     * A browser logged in to the served site as a new user granted only the
     * given capabilities.
     *
     * @param list<string> $capabilities
     */
    protected function browserAs(array $capabilities): SiteBrowser
    {
        return $this->browserForUser($this->userWith($capabilities));
    }

    /**
     * A browser logged in to the served site as a user this test case created.
     */
    protected function browserForUser(stdClass $user): SiteBrowser
    {
        self::assertTrue(validate_internal_user_password(core_user::get_user((int) $user->id, '*', MUST_EXIST), $this->passwords[(int) $user->id]), 'the stored password does not match');
        $browser = SiteBrowser::forSite();

        try {
            $browser->login($user->username, $this->passwords[(int) $user->id]);
        } catch (RuntimeException $runtimeException) {
            global $DB;

            // Moodle's own reason, from its failed-login event.
            $failure = $DB->get_records('logstore_standard_log', ['eventname' => '\core\event\user_login_failed'], 'id DESC', 'id, other', 0, 1);

            throw new RuntimeException($runtimeException->getMessage() . ' Moodle logged: ' . json_encode(array_values(array_map(static fn ($row) => $row->other, $failure))), 0, $runtimeException);
        }

        return $browser;
    }

    /**
     * A browser that went through Moodle's login form as the user, whether or
     * not Moodle then asks for a pending step (password change, profile,
     * policy) before any other page.
     */
    protected function browserLoggedInAs(stdClass $user): SiteBrowser
    {
        $browser = SiteBrowser::forSite();

        try {
            $browser->login($user->username, $this->passwords[(int) $user->id]);
        } catch (RuntimeException) {
            // The pending step answered the profile page: the session exists.
        }

        return $browser;
    }

    /**
     * A new user granted only the given capabilities at system level.
     *
     * @param list<string> $capabilities
     */
    protected function userWith(array $capabilities): stdClass
    {
        global $CFG;

        require_once $CFG->dirroot . '/user/lib.php';

        $suffix = bin2hex(random_bytes(4));
        $id = user_create_user((object) [
            'username' => 'it' . $suffix,
            'auth' => 'manual',
            'password' => 'It-' . $suffix . '-1',
            'firstname' => 'Integration',
            'lastname' => $suffix,
            'email' => 'it' . $suffix . '@example.com',
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
        ], true, false);
        $this->createdUsers[] = $id;
        // Set the password through the auth API: Moodle 4.5 does not hash
        // the password user_create_user() receives the way login checks it.
        update_internal_user_password(core_user::get_user($id, '*', MUST_EXIST), 'It-' . $suffix . '-1');
        $this->passwords[$id] = 'It-' . $suffix . '-1';

        if ($capabilities !== []) {
            $role = create_role('Integration ' . $suffix, 'it' . $suffix, '');
            $this->createdRoles[] = $role;
            $system = context_system::instance();
            set_role_contextlevels($role, [CONTEXT_SYSTEM]);

            foreach ($capabilities as $capability) {
                assign_capability($capability, CAP_ALLOW, $role, $system->id, true);
            }

            role_assign($role, $id, $system->id);
            $system->mark_dirty();
        }

        return core_user::get_user($id, '*', MUST_EXIST);
    }

    /**
     * The id of the queued adhoc row of the fixture's command with this
     * marker. The adapter queues rows without a user (MDL-027, item 5), so a
     * test finds its row by the marker in the custom data.
     */
    protected static function adhocRowId(string $marker): int
    {
        global $DB;

        $ids = $DB->get_fieldset_select('task_adhoc', 'id', 'classname = ? AND ' . $DB->sql_like('customdata', '?'), ['\local_fixtureone\task\queue_task', '%' . $marker . '%']);
        self::assertCount(1, $ids, 'one queued row for ' . $marker);

        return (int) reset($ids);
    }

    /**
     * Drop every queued row of the fixtures' adhoc transports, and the failure
     * rows: a row another test left claimed or rescheduled must not change
     * what the next test's tick or cron run sees.
     */
    private function clearFixtureQueues(): void
    {
        global $DB;

        foreach (['local_fixtureone', 'local_fixturetwo'] as $component) {
            $DB->delete_records('task_adhoc', ['classname' => '\\' . $component . '\task\queue_task']);
            $DB->delete_records($component . '_failed');
        }
    }
}
