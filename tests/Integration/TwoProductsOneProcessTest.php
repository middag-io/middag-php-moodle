<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use core\session\manager;
use local_fixtureone\app\HomeController as PageOne;
use local_fixtureone\app\Kernel as FixtureOne;
use local_fixturetwo\app\HomeController as PageTwo;
use local_fixturetwo\app\Kernel as FixtureTwo;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Integration\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Integration\Fixture\FixturePageController;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * Two products, the two fixture plugins, boot in one process of a real Moodle
 * site: each keeps its own kernel, request, container, gate, authenticator,
 * capability map, verifier, routes and session bags. Over HTTP, on the site
 * the job serves, both share Moodle's sesskey and notification queue.
 *
 * @internal
 */
#[CoversNothing]
final class TwoProductsOneProcessTest extends MoodleSiteTestCase
{
    private const string ONE = '/local/fixtureone/index.php';

    private const string TWO = '/local/fixturetwo/index.php';

    #[Test]
    public function eachProductHasItsOwnKernelAndRequest(): void
    {
        self::assertNotSame(FixtureOne::container(), FixtureTwo::container());
        self::assertNotSame(FixtureOne::request(), FixtureTwo::request());

        // A callback of the second product, called after the first booted,
        // resolves the second product's own kernel.
        self::assertSame('local_fixtureone', FixtureOne::component()->componentName());
        self::assertSame('local_fixturetwo', FixtureTwo::component()->componentName());
        self::assertSame('local_fixturetwo', FixtureTwo::get(HostComponentContextInterface::class)->componentName());
    }

    #[Test]
    public function eachProductResolvesOnlyItsOwnGate(): void
    {
        self::assertNotSame(FixtureOne::get(HttpKernelFactory::ACCESS_GATE_ID), FixtureTwo::get(HttpKernelFactory::ACCESS_GATE_ID));
        self::assertNotSame(FixtureOne::get(MoodleAuthenticator::class), FixtureTwo::get(MoodleAuthenticator::class));
        self::assertNotSame(FixtureOne::get(CsrfTokenVerifierInterface::class), FixtureTwo::get(CsrfTokenVerifierInterface::class));
    }

    #[Test]
    public function capabilitiesAreMappedPerProduct(): void
    {
        $mapOne = FixtureOne::get(MoodleCapabilityMap::class);
        $mapTwo = FixtureTwo::get(MoodleCapabilityMap::class);
        self::assertInstanceOf(MoodleCapabilityMap::class, $mapOne);
        self::assertInstanceOf(MoodleCapabilityMap::class, $mapTwo);
        self::assertSame('local/fixtureone:view', $mapOne->capabilityFor(FixtureComposition::VIEW_KEY));
        self::assertSame('local/fixturetwo:view', $mapTwo->capabilityFor(FixtureComposition::VIEW_KEY));

        // The same domain key, granted through the first product's capability
        // only: the first product's page opens, the second's is refused.
        manager::set_user($this->userWith(['local/fixtureone:view']));

        self::assertSame(AccessOutcome::Granted, FixtureOne::decideForAction(PageOne::class, 'index'));
        self::assertSame(AccessOutcome::CapabilityDenied, FixtureTwo::decideForAction(PageTwo::class, 'index'));
    }

    #[Test]
    public function noCrossRead(): void
    {
        $routesOne = FixtureOne::routing()->getRoutes();
        $routesTwo = FixtureTwo::routing()->getRoutes();

        self::assertNotNull($routesOne->get(PageOne::ROUTE_INDEX));
        self::assertNull($routesOne->get(PageTwo::ROUTE_INDEX));
        self::assertNotNull($routesTwo->get(PageTwo::ROUTE_INDEX));
        self::assertNull($routesTwo->get(PageOne::ROUTE_INDEX));

        self::assertNotSame(FixtureOne::get('cache.app'), FixtureTwo::get('cache.app'));
        self::assertNotSame(FixtureOne::get(HttpKernelFactory::SESSION_ID), FixtureTwo::get(HttpKernelFactory::SESSION_ID));
        self::assertNotSame(FixtureOne::get(CsrfTokenVerifierInterface::class), FixtureTwo::get(CsrfTokenVerifierInterface::class));
    }

    #[Test]
    public function theSesskeyIsSharedAndEachProductVerifiesWithItsOwnAuthenticator(): void
    {
        $browser = $this->browserAs([]);
        $one = $browser->get(self::ONE . '/session/read');
        $two = $browser->get(self::TWO . '/session/read');
        self::assertSame(200, $one->status, $one->body);
        self::assertSame(200, $two->status, $two->body);

        $sesskey = $one->json()['sesskey'] ?? null;
        self::assertIsString($sesskey);
        self::assertNotSame('', $sesskey);
        self::assertSame($sesskey, $two->json()['sesskey'] ?? null);

        // Both products accept the one Moodle sesskey on a state-changing
        // POST, and both refuse the POST without it.
        foreach (['local_fixtureone' => self::ONE, 'local_fixturetwo' => self::TWO] as $component => $entry) {
            $refused = $browser->post($entry . '/counter', ['value' => '1']);
            self::assertSame(403, $refused->status, $component . ': ' . $refused->body);
            self::assertSame(0, FixturePageController::counter($component));

            $accepted = $browser->post($entry . '/counter', ['value' => '1', 'sesskey' => $sesskey]);
            self::assertSame(200, $accepted->status, $component . ': ' . $accepted->body);
            self::assertSame(1, FixturePageController::counter($component));
            unset_config(FixturePageController::COUNTER_KEY, $component);
        }

        // One sesskey, two verifiers and two authenticators: neither product
        // reads the other's stateless state.
        self::assertNotSame(FixtureOne::get(CsrfTokenVerifierInterface::class), FixtureTwo::get(CsrfTokenVerifierInterface::class));
        self::assertNotSame(FixtureOne::get(MoodleAuthenticator::class), FixtureTwo::get(MoodleAuthenticator::class));
    }

    #[Test]
    public function aFlashOfOneProductIsNeverReadByTheOther(): void
    {
        $browser = $this->browserAs([]);
        self::assertSame(200, $browser->get(self::ONE . '/session/write')->status);

        // The next request, served by the other product, sees none of it.
        $two = $browser->get(self::TWO . '/session/read')->json();
        self::assertSame([], $two['flashes'] ?? null);
        self::assertSame([], $two['errors'] ?? null);
        self::assertNull($two['intended'] ?? null);

        $one = $browser->get(self::ONE . '/session/read')->json();
        self::assertSame(['from local_fixtureone'], $one['flashes']['success'] ?? null);
        self::assertSame(['title' => 'Title is required.'], $one['errors'] ?? null);
        self::assertSame('/local/fixtureone/index.php', $one['intended'] ?? null);
    }

    #[Test]
    public function theNotificationQueueAndTheSesskeyAreSiteWide(): void
    {
        $browser = $this->browserAs([]);
        self::assertSame(200, $browser->get(self::ONE . '/notifications/add')->status);

        // Queued while the first product served, drained while the second serves.
        self::assertContains('site-wide from local_fixtureone', $browser->get(self::TWO . '/notifications/fetch')->json());
        self::assertSame(
            $browser->get(self::ONE . '/session/read')->json()['sesskey'] ?? null,
            $browser->get(self::TWO . '/session/read')->json()['sesskey'] ?? null,
        );
    }

    #[Test]
    public function aBrokenProductDoesNotBreakAnotherProductsPage(): void
    {
        $flag = FixtureComposition::brokenFlag('local_fixturetwo');
        $log = (string) getenv('PHP_ERROR_LOG');
        $logSize = is_file($log) ? (int) filesize($log) : 0;
        touch($flag);

        try {
            $browser = $this->browserAs(['local/fixtureone:view']);

            // A Moodle page runs the broken product's navigation callback:
            // the page still renders, and the first product's page answers.
            $profile = $browser->get('/user/profile.php');
            self::assertSame(200, $profile->status, substr($profile->body, 0, 400));

            $page = $browser->get(self::ONE);
            self::assertSame(200, $page->status, $page->body);
            self::assertSame('local_fixtureone', $page->body);
        } finally {
            unlink($flag);
        }

        // The boot failure was logged at critical, naming the broken product.
        self::assertFileExists($log);
        $written = (string) file_get_contents($log, false, null, $logSize);
        self::assertMatchesRegularExpression('/critical.*local_fixturetwo|local_fixturetwo.*critical/i', $written);
    }

    #[Test]
    public function twoComponentsLoadTwoDumpedClasses(): void
    {
        // Both products boot in a new process, which dumps both containers
        // (a purge in this process may have removed them).
        $script = 'define("CLI_SCRIPT", true); require getenv("MIDDAG_MOODLE_ROOT") . "/config.php"; '
            . '\local_fixtureone\app\Kernel::container(); \local_fixturetwo\app\Kernel::container(); echo "booted";';
        $pipes = [];
        $process = proc_open(['timeout', '120', PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), (string) $output);
        self::assertStringEndsWith('booted', trim((string) $output));

        $one = new MoodleContainerCache('local_fixtureone', Environment::getEnvironment(), MoodleContainerCache::debug());
        $two = new MoodleContainerCache('local_fixturetwo', Environment::getEnvironment(), MoodleContainerCache::debug());
        self::assertNotSame($one->className(), $two->className());
        self::assertNotSame($one->path(), $two->path());

        $first = $one->load();
        $second = $two->load();
        self::assertInstanceOf($one->className(), $first);
        self::assertInstanceOf($two->className(), $second);
    }

    #[Test]
    public function theScheduledTaskPageListsBothProducts(): void
    {
        $page = $this->browserAs(['moodle/site:config'])->get('/admin/tool/task/scheduledtasks.php');

        self::assertSame(200, $page->status, substr($page->body, 0, 400));
        self::assertStringContainsString('local_fixtureone\task\recurring_task', $page->body);
        self::assertStringContainsString('local_fixturetwo\task\recurring_task', $page->body);
    }

    #[Test]
    public function anUpgradeOfBothProductsCompletes(): void
    {
        global $CFG;

        $versions = [];

        // Both plugins one step behind their version.php: Moodle's upgrade
        // runs both, and reloads their db files, in one process.
        foreach (['local_fixtureone', 'local_fixturetwo'] as $component) {
            $versions[$component] = (string) get_config($component, 'version');
            set_config('version', (string) ((int) $versions[$component] - 1), $component);
        }

        // Moodle skips the per-plugin check while the hash of every
        // version.php matches the one it stored.
        $hash = (string) get_config('core', 'allversionshash');
        set_config('allversionshash', '');

        $script = $CFG->dirroot . '/admin/cli/upgrade.php';

        if (!is_file($script)) {
            $script = dirname($CFG->dirroot) . '/admin/cli/upgrade.php';
        }

        try {
            $pipes = [];
            $process = proc_open(['timeout', '300', PHP_BINARY, $script, '--non-interactive'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            $status = proc_close($process);

            self::assertSame(0, $status, (string) $output);

            foreach ($versions as $component => $version) {
                self::assertSame($version, (string) $this->versionOnTheSite($component), $component . ': ' . $output);
            }
        } finally {
            foreach ($versions as $component => $version) {
                if ($this->versionOnTheSite($component) !== $version) {
                    set_config('version', $version, $component);
                }
            }

            if ((string) get_config('core', 'allversionshash') === '') {
                set_config('allversionshash', $hash);
            }
        }
    }

    private function versionOnTheSite(string $component): false|string
    {
        global $DB;

        return $DB->get_field('config_plugins', 'value', ['plugin' => $component, 'name' => 'version']);
    }
}
