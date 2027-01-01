<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Access;

use cache_helper;
use core\context\system;
use core\session\manager;
use core_external\util;
use LogicException;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Tests\Cases\Host\Browser;
use Middag\Moodle\Tests\Cases\Host\Composition;
use Middag\Moodle\Tests\Cases\Host\SiteProcess;
use xmldb_table;

/**
 * Asks by HTTP, at the web server of the site: a person signs in at the page of
 * Moodle, has roles of Moodle, and another system has a token of a service.
 */
final class AccessAdapter
{
    public const string NEW_BROWSER = '';

    public const string OLD_BROWSER = 'only with the origin';

    public const string PASSWORD = 'Case-Person-1';

    /** @var array<string, int> the people of the case, by the name that they have in it */
    private array $people = [];

    /** @var array<string, string> the keys that Moodle gave, by the name that they have in the case */
    private array $keys = [];

    /** @var array<string, Browser> */
    private array $browsers = [];

    /** The second of the case, and the one of the clock when it was said. */
    private int $now = 0;

    private int $since;

    /** @param array<string, mixed> $suite */
    public function __construct(array $suite, private readonly string $folder, private readonly string $browser)
    {
        global $CFG, $DB;

        require_once $CFG->dirroot . '/user/lib.php';

        $this->since = time();
        update_capabilities('local_cases');
        SiteProcess::application($folder, ['environment' => 'prod']);
        SiteProcess::settings([]);
        // Moodle ends a session that nobody used for a time, and the case has one of 12 hours.
        set_config('sessiontimeout', $suite['world']['session_seconds']);
        set_config('enablewebservices', 1);
        // A site that asks everybody to sign in has no public address, and the library follows it. In 5.3 a new site begins so.
        set_config('forcelogin', 0);

        foreach ($suite['world']['permissions'] as $sub => $customers) {
            $this->people[$sub] = $DB->get_field('user', 'id', ['username' => $sub]) ?: user_create_user((object) ['username' => $sub, 'password' => self::PASSWORD, 'firstname' => $sub, 'lastname' => 'Case', 'email' => "{$sub}@school.example", 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id], true, false);
            $this->people[$sub] = (int) $this->people[$sub];
            $this->give($sub, array_merge(...array_values($customers)));
        }
        file_put_contents("{$folder}/world.json", json_encode([
            'ids' => $this->people,
            'customers' => array_combine($this->people, array_map(static fn (array $customers): string => (string) array_key_first($customers), array_values($suite['world']['permissions']))),
            'contracts' => $suite['world']['contracts'],
        ], JSON_THROW_ON_ERROR));

        foreach (array_keys($suite['world']['credentials']) as $name) {
            $this->keys[$name] = $this->token();
        }
    }

    public function remove(): void
    {
        $this->source(true);

        foreach ($this->people as $person) {
            manager::destroy_user_sessions($person);
        }
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function sign_in(array $step): array
    {
        $this->pass($step['at']);
        $browser = $this->browsers[$step['as']] = new Browser();

        return ['entered' => $browser->signIn($step['sub'], self::PASSWORD) !== null];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function end_sessions(array $step): array
    {
        $this->pass($step['at']);
        $answer = (new Browser())->send('POST', '/local/cases/index.php/end-sessions?sub=' . rawurlencode($step['sub']), ['Accept' => 'application/json']);

        if ($answer['status'] !== 204) {
            throw new LogicException("Ending the sessions answered {$answer['status']}: {$answer['body']}");
        }

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function set(array $step): array
    {
        $this->pass($step['at']);
        $step['permissions'] === 'down' ? $this->source(false) : $this->give($step['sub'], $step['permissions']);

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function request(array $step): array
    {
        $this->pass($step['at']);
        $browser = isset($step['session']) ? $this->browsers[$step['session']] ?? throw new LogicException('Nobody signed in.') : new Browser();
        // The entry of the pages has the session, and the one for other systems has none.
        $target = '/local/cases/' . (str_starts_with($step['path'], '/v1/') ? 'api.php' : 'index.php') . $step['path'];
        $from = $step['from'] ?? 'nothing';
        $headers = $this->whereFrom($from) + ['Accept' => 'application/json'];

        // A page of another site does not have the token. It goes with the wrong origin all the same, so that the origin
        // is what refuses; the request that says no origin goes without it, so that the token is.
        if ($from !== 'nothing') {
            $browser->send('GET', '/local/cases/index.php/screen');
            $headers += isset($browser->cookies['XSRF-TOKEN']) ? ['X-XSRF-TOKEN' => $browser->cookies['XSRF-TOKEN']] : [];
        }

        if (isset($step['credential'])) {
            $key = $this->keys[$step['credential']] ?? $step['credential'];

            if (($step['credential_in'] ?? '') === 'address') {
                $target .= "?wstoken={$key}";
            } else {
                // `Authorization` does not reach PHP in the Apache of the image, and the library has a header of its own for that.
                $headers[MoodleAuthenticator::TOKEN_HEADER] = $key;
            }
        }

        if (isset($step['method_override'])) {
            $headers['X-HTTP-Method-Override'] = $step['method_override'];
            $target .= "?_method={$step['method_override']}";
        }

        @unlink("{$this->folder}/ran");
        $answer = $browser->send($step['method'], $target, $headers + (isset($step['body']) ? ['Content-Type' => 'application/json'] : []), isset($step['body']) ? json_encode((object) $step['body'], JSON_THROW_ON_ERROR) : '');
        $kept = implode(', ', $answer['headers']['cache-control'] ?? []);
        clearstatcache();

        return [
            'status' => $answer['status'],
            'ran' => is_file("{$this->folder}/ran"),
            'code' => json_decode($answer['body'], true)['error'] ?? null,
            'cacheable' => !str_contains($kept, 'private') && !str_contains($kept, 'no-store'),
        ];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function create_key(array $step): array
    {
        global $DB;

        $this->keys[$step['as']] = $this->token();

        return ['created' => $DB->record_exists('external_tokens', ['token' => $this->keys[$step['as']]])];
    }

    /** A key of another system is a token of the service of the plugin, for a person of Moodle. */
    private function token(): string
    {
        global $DB;

        return util::generate_token(EXTERNAL_TOKEN_PERMANENT, $DB->get_record('external_services', ['shortname' => 'cases_api'], '*', MUST_EXIST), $this->people['sub-ana'], system::instance());
    }

    /** The time of a session is in its row. The clock of the web server does not move. */
    private function pass(int $at): void
    {
        global $DB;

        // The seconds that the case itself takes are not of its time.
        $seconds = $at - $this->now - (time() - $this->since);
        [$this->now, $this->since] = [$at, time()];

        if ($seconds !== 0) {
            $DB->execute('UPDATE {sessions} SET timecreated = timecreated - :one, timemodified = timemodified - :two', ['one' => $seconds, 'two' => $seconds]);
        }
    }

    /** @param list<string> $permissions */
    private function give(string $sub, array $permissions): void
    {
        global $DB;

        role_unassign_all(['userid' => $this->people[$sub], 'component' => '']);

        foreach ($permissions as $permission) {
            $capability = Composition::CAPABILITIES[$permission];
            $name = 'cases_' . str_replace('.', '_', $permission);
            $role = $DB->get_field('role', 'id', ['shortname' => $name]) ?: create_role($name, $name, '');
            assign_capability($capability, CAP_ALLOW, $role, system::instance(), true);
            role_assign($role, $this->people[$sub], system::instance());
        }
    }

    /** Takes away what the permissions are read from, and brings it back. */
    private function source(bool $up): void
    {
        global $DB;

        $manager = $DB->get_manager();

        [$from, $to] = $up ? ['role_capabilities_away', 'role_capabilities'] : ['role_capabilities', 'role_capabilities_away'];

        if ($manager->table_exists($from)) {
            $manager->rename_table(new xmldb_table($from), $to);
        }

        if (!$up) {
            // Moodle keeps the permissions of a role.
            cache_helper::purge_by_definition('core', 'roledefs');
            accesslib_clear_all_caches(true);
        }
    }

    /** @return array<string, string> */
    private function whereFrom(string $from): array
    {
        [$origin, $site] = match ($from) {
            'app' => [Browser::ORIGIN, 'same-origin'],
            'other_site' => ['https://other.example', 'cross-site'],
            'sibling' => ['http://127.0.0.2', 'same-site'],
            'lookalike' => [Browser::ORIGIN . '.other.example', 'cross-site'],
            'null_origin' => ['null', 'cross-site'],
            'nothing' => [null, null],
        };

        return ($origin === null ? [] : ['Origin' => $origin])
            + ($site === null || $this->browser === self::OLD_BROWSER ? [] : ['Sec-Fetch-Site' => $site]);
    }
}
