<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Inertia;

use Closure;
use core\context\system;
use Middag\Framework\Http\Inertia\InertiaAdapter;
use Middag\Framework\Http\Inertia\InertiaFactory;
use Middag\Framework\Http\Inertia\InertiaVersionManager;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Inertia\MoodleInertiaBootstrap;
use moodle_page;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;
use stdClass;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

/**
 * MoodleInertiaBootstrap builds the plugin's InertiaConfiguration: the
 * compiled-bundle path (version hash), the URL generator over the plugin's
 * router and the first-visit HTML bootstrap, the SPA mount shell inside
 * Moodle's page layout with its assets on `$PAGE->requires`. It writes no
 * Inertia state itself. $CFG/$PAGE/$OUTPUT are global test fixtures and
 * core\component::get_component_directory() is driven from $GLOBALS
 * (bootstrap stub).
 *
 * @internal
 */
#[CoversClass(MoodleInertiaBootstrap::class)]
final class MoodleInertiaBootstrapCoverageTest extends TestCase
{
    private mixed $prevCfg;

    private mixed $prevPage;

    private mixed $prevOutput;

    private mixed $prevComponentDir;

    private ?string $tmpRoot = null;

    protected function setUp(): void
    {
        $this->prevCfg = $GLOBALS['CFG'] ?? null;
        $this->prevPage = $GLOBALS['PAGE'] ?? null;
        $this->prevOutput = $GLOBALS['OUTPUT'] ?? null;
        $this->prevComponentDir = $GLOBALS['__middag_test_component_dir'] ?? null;

        // Default fixtures: dirroot + a local_example component directory under it,
        // so componentWebBase() resolves to "/local/example" for every test unless
        // a test overrides them (e.g. the bundle-hash test points them at a temp
        // tree holding a real bundle file).
        $GLOBALS['CFG'] = (object) ['dirroot' => '/var/www/html/moodle', 'wwwroot' => 'https://moodle.test'];
        $GLOBALS['__middag_test_component_dir'] = '/var/www/html/moodle/local/example';
        $GLOBALS['PAGE'] = $this->makePage();
        $GLOBALS['OUTPUT'] = new class {
            public function header(): string
            {
                return '<moodle-header>';
            }

            public function footer(): string
            {
                return '<moodle-footer>';
            }
        };

        $this->resetInertiaStatics();
    }

    protected function tearDown(): void
    {
        $this->resetInertiaStatics();

        $GLOBALS['CFG'] = $this->prevCfg;
        $GLOBALS['PAGE'] = $this->prevPage;
        $GLOBALS['OUTPUT'] = $this->prevOutput;
        $GLOBALS['__middag_test_component_dir'] = $this->prevComponentDir;

        if ($this->tmpRoot !== null) {
            $this->deleteTree($this->tmpRoot);
            $this->tmpRoot = null;
        }
    }

    #[Test]
    public function testConfigurationDerivesTheBundlePathFromTheComponentDirectory(): void
    {
        $configuration = MoodleInertiaBootstrap::configuration($this->makeRouter(), 'local_example');

        self::assertSame('/var/www/html/moodle/local/example/amd/build/inertia_app.min.js', $configuration->bundlePath);
        self::assertNull($configuration->version);
        self::assertFalse(property_exists($configuration, 'sharedProps'), 'the host props are provider services');
    }

    #[Test]
    public function testConfigurationWritesNoInertiaState(): void
    {
        MoodleInertiaBootstrap::configuration($this->makeRouter(), 'local_example');

        self::assertNull(InertiaFactory::getHtmlBootstrap());
        self::assertNull((new ReflectionProperty(InertiaAdapter::class, 'urlResolver'))->getValue());
        self::assertNull((new ReflectionProperty(InertiaVersionManager::class, 'bundlePath'))->getValue());
    }

    #[Test]
    public function testTheUrlGeneratorGeneratesThroughThePluginRouter(): void
    {
        $router = $this->makeRouter('/generated/');
        $generator = MoodleInertiaBootstrap::configuration($router, 'local_example')->urlGenerator;
        self::assertInstanceOf(Closure::class, $generator);

        self::assertSame('/generated/dashboard', $generator('dashboard', ['id' => 7]));
        self::assertSame([['dashboard', ['id' => 7], UrlGeneratorInterface::ABSOLUTE_PATH]], $router->calls);
    }

    #[Test]
    public function testTheHtmlBootstrapBootsTheComponentBundleInsideMoodlesLayout(): void
    {
        $bootstrap = MoodleInertiaBootstrap::configuration($this->makeRouter(), 'local_example')->htmlBootstrap;
        self::assertInstanceOf(Closure::class, $bootstrap);

        $response = $bootstrap(['component' => 'Dashboard'], '{"component":"Dashboard"}', 'data-x="1"');

        self::assertInstanceOf(Response::class, $response);
        $html = (string) $response->getContent();
        self::assertStringStartsWith('<moodle-header>', $html);
        self::assertStringEndsWith('<moodle-footer>', $html);
        self::assertStringContainsString('class="middag-root"', $html);
        self::assertSame([['local_example/inertia_app', 'init']], $GLOBALS['PAGE']->requires->amd);
    }

    #[Test]
    public function testAPageWithoutAContextOrAUrlGetsTheSystemContextAndTheRequestUrl(): void
    {
        $page = $this->moodlePage();
        $GLOBALS['PAGE'] = $page;
        $GLOBALS['__middag_test_qualified_me'] = 'https://moodle.test/local/example/index.php/help';

        try {
            MoodleInertiaBootstrap::htmlBootstrap('local_example/inertia_app', ['component' => 'Help'], '{}', '');
        } finally {
            unset($GLOBALS['__middag_test_qualified_me']);
        }

        self::assertEquals(system::instance(), $page->context());
        self::assertSame('https://moodle.test/local/example/index.php/help', (string) $page->url);
    }

    #[Test]
    public function testAPageThatHasAContextAndAUrlKeepsThem(): void
    {
        $page = $this->moodlePage();
        $context = new stdClass();
        $page->set_context($context);
        $page->set_url('https://moodle.test/course/view.php?id=2');
        $GLOBALS['PAGE'] = $page;

        MoodleInertiaBootstrap::htmlBootstrap('local_example/inertia_app', ['component' => 'Help'], '{}', '');

        self::assertSame($context, $page->context());
        self::assertSame('https://moodle.test/course/view.php?id=2', (string) $page->url);
    }

    #[Test]
    public function testHtmlBootstrapRendersTheInertiaShellAndRegistersAssets(): void
    {
        $json = '{"component":"Home","props":[],"url":"/","version":"dev"}';

        $this->shipStylesheets('local/example');

        $response = MoodleInertiaBootstrap::htmlBootstrap('local_example/inertia_app', ['component' => 'Home'], $json, 'ignored-attr');

        self::assertInstanceOf(Response::class, $response);
        $body = $response->getContent();

        // Blocking appearance script emitted first (flash-of-wrong-theme guard).
        self::assertStringContainsString('middag-appearance', $body);
        // Mount div + JSON page-data script carry the configured app id ("app" default),
        // and the mount div the Frankenstyle scope of the component that owns the context.
        self::assertStringContainsString('<div id="app" class="middag-root" data-middag-scope="local_example"></div>', $body);
        self::assertStringContainsString('<script type="application/json" data-page="app">' . $json . '</script>', $body);
        // Appearance script precedes the mount div.
        self::assertLessThan(strpos($body, 'middag-root'), strpos($body, 'middag-appearance'));

        // AMD init + both plugin stylesheets registered against $PAGE->requires.
        self::assertSame([['local_example/inertia_app', 'init']], $GLOBALS['PAGE']->requires->amd);
        self::assertSame(
            ['/local/example/styles/middag-app.css', '/local/example/styles/isolation.css'],
            $GLOBALS['PAGE']->requires->css,
        );
    }

    #[Test]
    public function testHtmlBootstrapHonoursThePluginConfiguredAppId(): void
    {
        InertiaFactory::setAppId('middag-app');

        $response = MoodleInertiaBootstrap::htmlBootstrap('local_example/inertia_app', [], '{}', '');
        $body = $response->getContent();

        self::assertStringContainsString('<div id="middag-app" class="middag-root" data-middag-scope="local_example"></div>', $body);
        self::assertStringContainsString('data-page="middag-app"', $body);
    }

    #[Test]
    public function testHtmlBootstrapScopesTheMountToTheComponentOfTheAmdModule(): void
    {
        $this->shipStylesheets('mod/unidade');

        $response = MoodleInertiaBootstrap::htmlBootstrap('mod_unidade/inertia_app', [], '{}', '');

        self::assertStringContainsString('data-middag-scope="mod_unidade"', (string) $response->getContent());
    }

    #[Test]
    public function testHtmlBootstrapDerivesAssetPathsFromTheComponentDirectory(): void
    {
        // A non-"local" plugin type must not double a "/local/" prefix: the web
        // base comes from the component directory relative to dirroot verbatim.
        $this->shipStylesheets('mod/unidade');

        MoodleInertiaBootstrap::htmlBootstrap('mod_unidade/inertia_app', [], '{}', '');

        self::assertSame(
            ['/mod/unidade/styles/middag-app.css', '/mod/unidade/styles/isolation.css'],
            $GLOBALS['PAGE']->requires->css,
        );
    }

    #[Test]
    public function testHtmlBootstrapSkipsStylesheetsTheConsumerDoesNotShip(): void
    {
        // `styles/` is a convention, not a requirement — a consumer whose CSS is
        // emitted elsewhere ships neither file. Linking them anyway would put a
        // 404 per sheet on every Inertia page it serves, with no way to opt out.
        // Nothing is created under the temp dirroot here, so both are absent.
        $this->tmpRoot = sys_get_temp_dir() . '/middag_inertia_' . uniqid('', true);
        mkdir($this->tmpRoot . '/local/example', 0o777, true);

        $GLOBALS['CFG']->dirroot = $this->tmpRoot;
        $GLOBALS['__middag_test_component_dir'] = $this->tmpRoot . '/local/example';

        $response = MoodleInertiaBootstrap::htmlBootstrap('local_example/inertia_app', [], '{}', '');

        self::assertSame([], $GLOBALS['PAGE']->requires->css);
        // The rest of the bootstrap is unaffected — only the <link>s are skipped.
        self::assertSame([['local_example/inertia_app', 'init']], $GLOBALS['PAGE']->requires->amd);
        self::assertStringContainsString('class="middag-root"', (string) $response->getContent());
    }

    #[Test]
    public function testHtmlBootstrapLinksOnlyTheStylesheetThatExists(): void
    {
        // Per-sheet check, not all-or-nothing: a consumer shipping one of the two
        // gets that one linked and no 404 for the other.
        $this->tmpRoot = sys_get_temp_dir() . '/middag_inertia_' . uniqid('', true);
        mkdir($this->tmpRoot . '/local/example/styles', 0o777, true);
        file_put_contents($this->tmpRoot . '/local/example/styles/isolation.css', '/* isolation */');

        $GLOBALS['CFG']->dirroot = $this->tmpRoot;
        $GLOBALS['__middag_test_component_dir'] = $this->tmpRoot . '/local/example';

        MoodleInertiaBootstrap::htmlBootstrap('local_example/inertia_app', [], '{}', '');

        self::assertSame(['/local/example/styles/isolation.css'], $GLOBALS['PAGE']->requires->css);
    }

    /**
     * Materialises both conventional stylesheets under a temp dirroot and points
     * $CFG/the component directory at it, so the is_readable() guard in
     * htmlBootstrap() sees real files.
     *
     * @param string $relBase component directory relative to dirroot, e.g. `local/example`
     */
    private function shipStylesheets(string $relBase): void
    {
        $this->tmpRoot = sys_get_temp_dir() . '/middag_inertia_' . uniqid('', true);
        $stylesDir = $this->tmpRoot . '/' . $relBase . '/styles';
        mkdir($stylesDir, 0o777, true);

        foreach (['middag-app.css', 'isolation.css'] as $sheet) {
            file_put_contents($stylesDir . '/' . $sheet, '/* ' . $sheet . ' */');
        }

        $GLOBALS['CFG']->dirroot = $this->tmpRoot;
        $GLOBALS['__middag_test_component_dir'] = $this->tmpRoot . '/' . $relBase;
    }

    private function resetInertiaStatics(): void
    {
        (new ReflectionProperty(InertiaVersionManager::class, 'manualVersion'))->setValue(null, null);
        (new ReflectionProperty(InertiaVersionManager::class, 'bundlePath'))->setValue(null, null);
        (new ReflectionProperty(InertiaAdapter::class, 'urlResolver'))->setValue(null, null);
        (new ReflectionProperty(InertiaFactory::class, 'htmlBootstrap'))->setValue(null, null);
        (new ReflectionProperty(InertiaFactory::class, 'appId'))->setValue(null, 'app');
    }

    /**
     * Recording $PAGE stand-in: a public `requires` object logging js_call_amd()
     * modules and css() stylesheet URLs, mirroring Moodle's page_requirements.
     */
    /**
     * A moodle_page stand-in with the members the first visit reads: the
     * context Moodle keeps in `_context`, and whether a URL was set.
     */
    private function moodlePage(): moodle_page
    {
        if (!class_exists('moodle_page', false)) {
            eval('class moodle_page { public ?object $requires = null; public mixed $url = null; protected mixed $_context = null; private bool $urlset = false; public function set_context(mixed $context): void { $this->_context = $context; } public function context(): mixed { return $this->_context; } public function has_set_url(): bool { return $this->urlset; } public function set_url(mixed $url): void { $this->urlset = true; $this->url = $url; } }');
        }

        $page = new moodle_page();
        $page->requires = $this->makePage()->requires;

        return $page;
    }

    private function makePage(): object
    {
        $requires = new class {
            /** @var list<array{0: string, 1: string}> */
            public array $amd = [];

            /** @var list<string> */
            public array $css = [];

            public function js_call_amd(string $fullmodule, string $func, array $params = []): void
            {
                $this->amd[] = [$fullmodule, $func];
            }

            public function css(string $stylesheet): void
            {
                $this->css[] = $stylesheet;
            }
        };

        return new class($requires) {
            public function __construct(public object $requires) {}
        };
    }

    /**
     * Recording RouterInterface stand-in: generateUrl() logs its arguments and
     * returns a deterministic "{prefix}{route}" URL.
     */
    private function makeRouter(string $prefix = '/url/'): object
    {
        return new class($prefix) implements RouterInterface {
            /** @var list<array{0: string, 1: array<string, mixed>, 2: int}> */
            public array $calls = [];

            private RequestContext $context;

            public function __construct(private readonly string $prefix)
            {
                $this->context = new RequestContext();
            }

            public function getRoutes(): RouteCollection
            {
                return new RouteCollection();
            }

            public function getContext(): RequestContext
            {
                return $this->context;
            }

            public function setContext(RequestContext $context): void
            {
                $this->context = $context;
            }

            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return $this->generateUrl($name, $parameters, $referenceType);
            }

            public function scanAnnotations(ContainerInterface $container, ?string $specificClass = null): void {}

            public function register(string $name, string $path, string $controller, string $method, array $requirements = [], array $methods = []): void {}

            public function generateUrl(string $route, array $parameters = [], int $referenceType = 1): string
            {
                $this->calls[] = [$route, $parameters, $referenceType];

                return $this->prefix . $route;
            }
        };
    }

    private function deleteTree(string $path): void
    {
        if (is_dir($path)) {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    $this->deleteTree($path . '/' . $entry);
                }
            }
            @rmdir($path);

            return;
        }

        if (file_exists($path)) {
            @unlink($path);
        }
    }
}
