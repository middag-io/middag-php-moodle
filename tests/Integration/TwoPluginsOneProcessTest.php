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
use local_fixtureone\app\PluginFacade as FacadeOne;
use local_fixtureone\app\PluginHookFacade as HookFacadeOne;
use local_fixtureone\app\PluginModel as ModelOne;
use local_fixturetwo\app\HomeController as PageTwo;
use local_fixturetwo\app\Kernel as FixtureTwo;
use local_fixturetwo\app\PluginFacade as FacadeTwo;
use local_fixturetwo\app\PluginHookFacade as HookFacadeTwo;
use local_fixturetwo\app\PluginModel as ModelTwo;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Runtime\MoodleEnvironmentHint;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Integration\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Integration\Fixture\FixturePageController;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\SiteBrowser;
use PHPUnit\Framework\Attributes\Test;

/**
 * Two plugins, the two fixture plugins, boot in one process of a real Moodle
 * site: each keeps its own kernel, request, container, gate, authenticator,
 * capability map, verifier, routes and session bags. Over HTTP, on the site
 * the job serves, both share Moodle's sesskey and notification queue.
 *
 * @internal
 */
final class TwoPluginsOneProcessTest extends MoodleSiteTestCase
{
    private const string ONE = '/local/fixtureone/index.php';

    private const string TWO = '/local/fixturetwo/index.php';

    private const string ONE_API = '/local/fixtureone/api.php/api/hello';

    private const string TWO_API = '/local/fixturetwo/api.php/api/hello';

    #[Test]
    public function eachPluginHasItsOwnKernelAndRequest(): void
    {
        self::assertNotSame(FixtureOne::container(), FixtureTwo::container());
        self::assertNotSame(FixtureOne::request(), FixtureTwo::request());

        // A callback of the second plugin, called after the first booted,
        // resolves the second plugin's own kernel.
        self::assertSame('local_fixtureone', FixtureOne::component()->componentName());
        self::assertSame('local_fixturetwo', FixtureTwo::component()->componentName());
        self::assertSame('local_fixturetwo', FixtureTwo::get(HostComponentContextInterface::class)->componentName());
    }

    #[Test]
    public function eachPluginResolvesOnlyItsOwnGate(): void
    {
        self::assertNotSame(FixtureOne::get(HttpKernelFactory::ACCESS_GATE_ID), FixtureTwo::get(HttpKernelFactory::ACCESS_GATE_ID));
        self::assertNotSame(FixtureOne::get(MoodleAuthenticator::class), FixtureTwo::get(MoodleAuthenticator::class));
        self::assertNotSame(FixtureOne::get(CsrfTokenVerifierInterface::class), FixtureTwo::get(CsrfTokenVerifierInterface::class));
    }

    #[Test]
    public function capabilitiesAreMappedPerPlugin(): void
    {
        $mapOne = FixtureOne::get(MoodleCapabilityMap::class);
        $mapTwo = FixtureTwo::get(MoodleCapabilityMap::class);
        self::assertInstanceOf(MoodleCapabilityMap::class, $mapOne);
        self::assertInstanceOf(MoodleCapabilityMap::class, $mapTwo);
        self::assertSame('local/fixtureone:view', $mapOne->capabilityFor(FixtureComposition::VIEW_KEY));
        self::assertSame('local/fixturetwo:view', $mapTwo->capabilityFor(FixtureComposition::VIEW_KEY));

        // The same domain key, granted through the first plugin's capability
        // only: the first plugin's page opens, the second's is refused.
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
    public function theSesskeyIsSharedAndEachPluginVerifiesWithItsOwnAuthenticator(): void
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

        // Both plugins accept the one Moodle sesskey on a state-changing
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

        // One sesskey, two verifiers and two authenticators: neither plugin
        // reads the other's stateless state.
        self::assertNotSame(FixtureOne::get(CsrfTokenVerifierInterface::class), FixtureTwo::get(CsrfTokenVerifierInterface::class));
        self::assertNotSame(FixtureOne::get(MoodleAuthenticator::class), FixtureTwo::get(MoodleAuthenticator::class));
    }

    #[Test]
    public function aFlashOfOnePluginIsNeverReadByTheOther(): void
    {
        $browser = $this->browserAs([]);
        self::assertSame(200, $browser->get(self::ONE . '/session/write')->status);

        // The next request, served by the other plugin, sees none of it.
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

        // Queued while the first plugin served, drained while the second serves.
        self::assertContains('site-wide from local_fixtureone', $browser->get(self::TWO . '/notifications/fetch')->json());
        self::assertSame(
            $browser->get(self::ONE . '/session/read')->json()['sesskey'] ?? null,
            $browser->get(self::TWO . '/session/read')->json()['sesskey'] ?? null,
        );
    }

    #[Test]
    public function aBrokenPluginDoesNotBreakAnotherPluginsPage(): void
    {
        $flag = FixtureComposition::brokenFlag('local_fixturetwo');
        $log = (string) getenv('PHP_ERROR_LOG');
        $logSize = is_file($log) ? (int) filesize($log) : 0;
        touch($flag);

        try {
            $browser = $this->browserAs(['local/fixtureone:view']);

            // A Moodle page runs the broken plugin's navigation callback:
            // the page still renders, and the first plugin's page answers.
            $profile = $browser->get('/user/profile.php');
            self::assertSame(200, $profile->status, substr($profile->body, 0, 400));

            $page = $browser->get(self::ONE);
            self::assertSame(200, $page->status, $page->body);
            self::assertSame('local_fixtureone', $page->body);
        } finally {
            unlink($flag);
        }

        // The boot failure was logged at critical, naming the broken plugin.
        self::assertFileExists($log);
        $written = (string) file_get_contents($log, false, null, $logSize);
        self::assertMatchesRegularExpression('/critical.*local_fixturetwo|local_fixturetwo.*critical/i', $written);
    }

    #[Test]
    public function differentRequestsEachBootTheirOwnPlugin(): void
    {
        $browser = $this->browserAs([]);

        self::assertSame('local_fixtureone', $browser->get(self::ONE . '/session/read')->json()['component'] ?? null);
        self::assertSame('local_fixturetwo', $browser->get(self::TWO . '/session/read')->json()['component'] ?? null);
    }

    #[Test]
    public function eachPluginResolvesOnlyItsOwnContainer(): void
    {
        self::assertNotSame(FixtureOne::container(), FixtureTwo::container());
        self::assertSame(FixtureOne::container(), FixtureOne::container());
        self::assertNotSame(FixtureOne::get(HttpKernelFactory::ACCESS_GATE_ID), FixtureTwo::get(HttpKernelFactory::ACCESS_GATE_ID));
    }

    #[Test]
    public function eachPluginBindsItsOwnFacadeSlot(): void
    {
        FixtureOne::container();
        FixtureTwo::container();

        self::assertSame(FacadeOne::class, AbstractFacade::slotOf(HookFacadeOne::class));
        self::assertSame(FacadeTwo::class, AbstractFacade::slotOf(HookFacadeTwo::class));
        self::assertInstanceOf(HookManagerInterface::class, HookFacadeOne::getFacadeRoot());
        self::assertInstanceOf(HookManagerInterface::class, HookFacadeTwo::getFacadeRoot());
        self::assertNotSame(HookFacadeOne::getFacadeRoot(), HookFacadeTwo::getFacadeRoot());
    }

    #[Test]
    public function eachPluginKeepsItsOwnModelSlot(): void
    {
        FixtureOne::container();
        FixtureTwo::container();

        self::assertNotNull(ModelOne::getConnectionResolver());
        self::assertNotNull(ModelTwo::getConnectionResolver());
        self::assertNotSame(ModelOne::getConnectionResolver(), ModelTwo::getConnectionResolver());
    }

    #[Test]
    public function eachPluginUsesItsOwnComponentContext(): void
    {
        self::assertSame('local_fixtureone', FixtureOne::get(HostComponentContextInterface::class)->componentName());
        self::assertSame('local_fixturetwo', FixtureTwo::get(HostComponentContextInterface::class)->componentName());
        self::assertSame('local_fixturetwo', FixtureTwo::component()->componentName());
    }

    #[Test]
    public function eachPluginRegistersItsOwnRoutes(): void
    {
        self::assertNotNull(FixtureOne::routing()->getRoutes()->get(PageOne::ROUTE_INDEX));
        self::assertNull(FixtureOne::routing()->getRoutes()->get(PageTwo::ROUTE_INDEX));
        self::assertNotNull(FixtureTwo::routing()->getRoutes()->get(PageTwo::ROUTE_INDEX));
        self::assertNull(FixtureTwo::routing()->getRoutes()->get(PageOne::ROUTE_INDEX));
    }

    #[Test]
    public function bothPluginsUseTheSharedMoodleSesskey(): void
    {
        $browser = $this->browserAs([]);
        $sesskey = $browser->get(self::ONE . '/session/read')->json()['sesskey'] ?? null;

        self::assertIsString($sesskey);
        self::assertNotSame('', $sesskey);
        self::assertSame($sesskey, $browser->get(self::TWO . '/session/read')->json()['sesskey'] ?? null);
    }

    #[Test]
    public function aCallbackOfTheSecondPluginWorksOnTheFirstPluginsPage(): void
    {
        // The second plugin's gate, with its own capability map, decides on
        // the first plugin's page.
        $granted = $this->browserAs(['local/fixturetwo:view'])->get(self::ONE . '/other/callback');
        self::assertSame(200, $granted->status, $granted->body);
        self::assertSame(['component' => 'local_fixturetwo', 'outcome' => 'Granted'], $granted->json());

        $denied = $this->browserAs(['local/fixtureone:view'])->get(self::ONE . '/other/callback')->json();
        self::assertSame(['component' => 'local_fixturetwo', 'outcome' => 'CapabilityDenied'], $denied);
    }

    #[Test]
    public function noPluginReadsAnotherPluginsServicesGateOrTokenServices(): void
    {
        self::assertNotSame(FixtureOne::get(HttpKernelFactory::ACCESS_GATE_ID), FixtureTwo::get(HttpKernelFactory::ACCESS_GATE_ID));
        self::assertNotSame(FixtureOne::get('cache.app'), FixtureTwo::get('cache.app'));
        self::assertNotSame(FixtureOne::get(MoodleCapabilityMap::class), FixtureTwo::get(MoodleCapabilityMap::class));

        // Each plugin accepts the tokens of its own service only.
        $this->enableWebServices();
        $user = $this->userWith([]);
        $two = $this->tokenFor($user, 'local_fixturetwo');
        $headers = ['Authorization' => 'Bearer ' . $two, 'Accept' => 'application/json'];

        self::assertSame(401, SiteBrowser::forSite()->get(self::ONE_API, $headers)->status);
        $answer = SiteBrowser::forSite()->get(self::TWO_API, $headers);
        self::assertSame(200, $answer->status, $answer->body);
        self::assertSame('local_fixturetwo:hello', $answer->body);
    }

    #[Test]
    public function theInertiaConfigurationIsWrittenByTheServingPlugin(): void
    {
        $browser = $this->browserAs([]);

        $one = $browser->get(self::ONE . '/inertia/urls')->json();
        self::assertNotNull($one['urls']['fixtureone_index'] ?? null, json_encode($one) ?: '');
        self::assertNull($one['urls']['fixturetwo_index']);

        $two = $browser->get(self::TWO . '/inertia/urls')->json();
        self::assertNull($two['urls']['fixtureone_index']);
        self::assertNotNull($two['urls']['fixturetwo_index'] ?? null, json_encode($two) ?: '');
    }

    #[Test]
    public function aNestedHandleOfAnotherPluginIsASubRequest(): void
    {
        // The second plugin handles a request inside the first plugin's:
        // its action runs, and its Inertia listener wrote nothing, so the
        // URL generator is still the serving plugin's.
        $nested = $this->browserAs([])->get(self::ONE . '/other/nested');

        self::assertSame(200, $nested->status, $nested->body);
        $json = $nested->json();
        self::assertSame('local_fixturetwo', $json['component'] ?? null);
        self::assertNotNull($json['urls']['fixtureone_index'] ?? null, $nested->body);
        self::assertNull($json['urls']['fixturetwo_index']);
    }

    #[Test]
    public function aBatchedAjaxCallOfTheSecondPluginAnswers(): void
    {
        $browser = $this->browserAs([]);
        $sesskey = (string) ($browser->get(self::ONE . '/session/read')->json()['sesskey'] ?? '');
        $calls = [
            ['index' => 0, 'methodname' => 'local_fixtureone_component', 'args' => []],
            ['index' => 1, 'methodname' => 'local_fixturetwo_component', 'args' => []],
        ];

        $answer = $browser->send('POST', '/lib/ajax/service.php?sesskey=' . $sesskey . '&info=fixtures', (string) json_encode($calls), ['Content-Type' => 'application/json']);
        self::assertSame(200, $answer->status, $answer->body);
        $results = $answer->json();

        self::assertSame(['error' => false, 'data' => ['component' => 'local_fixtureone', 'outcome' => 'Granted']], $results[0] ?? null, $answer->body);
        self::assertSame(['error' => false, 'data' => ['component' => 'local_fixturetwo', 'outcome' => 'Granted']], $results[1] ?? null, $answer->body);
    }

    #[Test]
    public function twoComponentsLoadTwoDumpedClasses(): void
    {
        // Both plugins boot in a new process, which dumps both containers
        // (a purge in this process may have removed them).
        $script = 'define("CLI_SCRIPT", true); require getenv("MIDDAG_MOODLE_ROOT") . "/config.php"; '
            . '\\' . FixtureOne::class . '::container(); \\' . FixtureTwo::class . '::container(); echo "booted";';
        $pipes = [];
        $process = proc_open(['timeout', '120', PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), (string) $output);
        self::assertStringEndsWith('booted', trim((string) $output));

        // The boot reads the environment of Moodle before the dump key. This
        // process may have booted no plugin yet, and the key needs the same.
        MoodleEnvironmentHint::report();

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
    public function theScheduledTaskPageListsBothPlugins(): void
    {
        $page = $this->browserAs(['moodle/site:config'])->get('/admin/tool/task/scheduledtasks.php');

        self::assertSame(200, $page->status, substr($page->body, 0, 400));
        self::assertStringContainsString('local_fixtureone\task\recurring_task', $page->body);
        self::assertStringContainsString('local_fixturetwo\task\recurring_task', $page->body);
    }

    #[Test]
    public function anUpgradeOfBothPluginsCompletes(): void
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
