<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Controller;

use core\context;
use core\context\course as context_course;
use core\context\module as context_module;
use core\exception\coding_exception;
use core\output\renderable;
use core\output\renderer_base;
use core\url as moodle_url;
use LogicException;
use Middag\Framework\Form\AbstractForm;
use Middag\Framework\Form\Contract\FormValidatorInterface;
use Middag\Framework\Form\Renderer\RendererRegistry;
use Middag\Framework\Http\Inertia\InertiaAdapter;
use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Framework\Http\Inertia\InertiaResponse;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Runtime\MoodleHostContext;
use Middag\Ui\Form\Contract\FormInterface;
use Middag\Ui\Form\Contract\FormRendererInterface;
use Middag\Ui\Form\FormState;
use Middag\Ui\Shared\Enum\RenderTarget;
use Middag\Ui\Shared\ValueObject\RendererOutput;
use moodleform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use TypeError;

require_once __DIR__ . '/../../stubs/formslib.php';

/**
 * Coverage for the base controller.
 *
 * AbstractController is abstract, so it is exercised through a concrete
 * subclass ({@see CoverageController}) that exposes each protected/private-path
 * method via public proxies. The Moodle page-setup runtime is stood in with
 * recording $PAGE/$OUTPUT doubles + $CFG; the container is a tiny PSR-11 map
 * carrying recording doubles.
 *
 * ContextSupport::system() surfaces a TypeError by design of the bootstrap stub
 * (core\context\system::instance() returns a base core\context that the
 * wrapper's context_system return type rejects); the null/system fallback
 * branches are therefore asserted through that TypeError, mirroring
 * ContextSupportCoverageTest.
 *
 * @internal
 */
#[CoversClass(AbstractController::class)]
final class AbstractControllerCoverageTest extends TestCase
{
    private object $page;

    private object $output;

    private mixed $prevPage;

    private mixed $prevOutput;

    private mixed $prevCfg;

    /** @var array<string, mixed> */
    private array $prevServer = [];

    protected function setUp(): void
    {
        $this->page = $this->makePage();
        $this->output = $this->makeOutput();

        // adminExternalpageSetup / adminLoadNavigation require_once $CFG->libdir.'/adminlib.php';
        // point libdir at a temp dir holding an empty adminlib so the include resolves.
        $libdir = sys_get_temp_dir() . '/middag_abstract_controller_test';
        if (!is_dir($libdir)) {
            mkdir($libdir, 0o777, true);
        }
        file_put_contents($libdir . '/adminlib.php', "<?php\n");

        $this->prevPage = $GLOBALS['PAGE'] ?? null;
        $this->prevOutput = $GLOBALS['OUTPUT'] ?? null;
        $this->prevCfg = $GLOBALS['CFG'] ?? null;
        $this->prevServer = $_SERVER;

        $GLOBALS['PAGE'] = $this->page;
        $GLOBALS['OUTPUT'] = $this->output;
        $GLOBALS['CFG'] = (object) ['libdir' => $libdir, 'wwwroot' => 'https://moodle.test'];

        unset($GLOBALS['__middag_test_admin_externalpage'], $GLOBALS['__middag_test_admin_root']);

        // The Inertia URL generator is a boot-time seam; wire a deterministic one
        // so inertiaLocation()/inertiaRedirect() resolve without a real router.
        InertiaAdapter::setUrlGenerator(static fn (string $route, array $params = []): string => '/resolved/' . $route);
    }

    protected function tearDown(): void
    {
        $GLOBALS['PAGE'] = $this->prevPage;
        $GLOBALS['OUTPUT'] = $this->prevOutput;
        $GLOBALS['CFG'] = $this->prevCfg;
        $_SERVER = $this->prevServer;

        unset($GLOBALS['__middag_test_admin_externalpage'], $GLOBALS['__middag_test_admin_root']);

        InertiaManager::flush();

        // Reset the static Inertia URL resolver so nothing leaks into siblings.
        (new ReflectionProperty(InertiaAdapter::class, 'urlResolver'))->setValue(null, null);
    }

    // =========================================================================
    // Container & Request wiring
    // =========================================================================

    #[Test]
    public function aControllerThatNamesOnlyTheCourseResolvesItsContext(): void
    {
        foreach ([3, (object) ['id' => 3]] as $course) {
            $controller = $this->readyRenderController();
            $controller->setCourse($course);
            (new ReflectionMethod($controller, 'resolveContext'))->invoke($controller);

            self::assertNotNull((new ReflectionProperty(AbstractController::class, 'context'))->getValue($controller));
        }
    }

    #[Test]
    public function testSetContainerInitializesRequestFromGlobalsWhenNoneInjected(): void
    {
        $controller = new CoverageController();
        $controller->setContainer($this->makeContainer([]));

        // initializeRequest built a Request from globals (no prior setRequest),
        // so isJson() can now read it (defaults to non-JSON here).
        self::assertFalse($controller->callIsJson());
    }

    #[Test]
    public function testSetRequestKeepsInjectedRequest(): void
    {
        $controller = new CoverageController();
        $request = new Request(server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $controller->setRequest($request);

        // setContainer must NOT overwrite the already-injected request.
        $controller->setContainer($this->makeContainer([]));

        self::assertTrue($controller->callIsJson());
    }

    // =========================================================================
    // handle() lifecycle + handled guard
    // =========================================================================

    #[Test]
    public function testHandleRunsSetupOnceThenShortCircuits(): void
    {
        $controller = $this->makeController(new Request(), $this->makeContainer([]), new context(1));
        $controller->setPageUrl(new moodle_url('/page'));

        $controller->handle();
        self::assertArrayHasKey('context', $this->page->calls);

        // Second handle() must return early (handled flag) — no further page work.
        $this->page->calls = [];
        $controller->handle();

        self::assertSame([], $this->page->calls);
    }

    #[Test]
    public function testHandleRunsAgainForANewRequest(): void
    {
        $controller = $this->readyRenderController();
        $controller->handle();

        // A shared controller bound to the next request sets its page up again.
        $this->page->calls = [];
        $controller->setRequest(new Request());
        $controller->setContext(new context(1));
        $controller->setPageUrl(new moodle_url('/page'));
        $controller->handle();

        self::assertArrayHasKey('context', $this->page->calls);
        self::assertTrue($controller->exposeHandled());
    }

    #[Test]
    public function testPageSettingsOfOneRequestDoNotReachTheNextRequest(): void
    {
        $controller = $this->readyRenderController();
        $controller->addPageNavbar('first');
        $controller->setPageTitle('First');
        $controller->handle();
        $controller->setCourse($this->makeCourse(3));

        $controller->setRequest(new Request());

        self::assertFalse($controller->exposeHandled());
        self::assertSame([], (new ReflectionProperty(AbstractController::class, 'pageNavbar'))->getValue($controller));
        self::assertSame('Default title', (new ReflectionProperty(AbstractController::class, 'pageTitle'))->getValue($controller));
        self::assertNull((new ReflectionProperty(AbstractController::class, 'course'))->getValue($controller));
        self::assertNull((new ReflectionProperty(AbstractController::class, 'context'))->getValue($controller));
    }

    #[Test]
    public function testPreHandleDefaultHookIsNoopObservedThroughSetForm(): void
    {
        // The default preHandle() is an empty hook. setForm() always runs it
        // (see setForm()), so on a controller that does not override preHandle()
        // the form is stored without any further lifecycle side effect: handle()
        // is not triggered and the handled flag stays false.
        $controller = new CoverageController();
        $controller->setRequest(new Request());

        $controller->setForm(new ControllerFormDouble());

        self::assertInstanceOf(ControllerFormDouble::class, $controller->exposeForm());
        self::assertFalse($controller->exposeHandled());
    }

    // =========================================================================
    // Forms
    // =========================================================================

    #[Test]
    public function testSetFormThrowsWhenClassStringDoesNotExist(): void
    {
        $controller = new CoverageController();

        $this->expectException(coding_exception::class);
        $this->expectExceptionMessage("The form class 'This\\Class\\Does\\Not\\Exist' does not exist.");
        $controller->setForm('This\Class\Does\Not\Exist');
    }

    #[Test]
    public function testSetFormInstantiatesFromClassString(): void
    {
        $controller = new CoverageController();
        $controller->setRequest(new Request());

        $controller->setForm(DummyFormForController::class, ['param' => 1]);

        $form = $controller->exposeForm();
        self::assertInstanceOf(DummyFormForController::class, $form);
        self::assertSame(['param' => 1], $form->_customdata, 'a moodleform gets the params as its custom data');
    }

    #[Test]
    public function testSetFormStoresObjectVerbatim(): void
    {
        $controller = new CoverageController();
        $controller->setRequest(new Request());

        $form = new ControllerFormDouble();

        $controller->setForm($form);

        self::assertSame($form, $controller->exposeForm());
    }

    #[Test]
    public function testSetFormAlwaysInvokesPreHandleHook(): void
    {
        // setForm() unconditionally runs the preHandle() lifecycle hook before
        // building the form. A subclass overriding preHandle() observes the call.
        $controller = new PreHandleCoverageController();
        $controller->setRequest(new Request());
        self::assertFalse($controller->preHandleRan);

        $controller->setForm(new ControllerFormDouble());

        self::assertTrue($controller->preHandleRan);
        self::assertInstanceOf(ControllerFormDouble::class, $controller->exposeForm());
    }

    #[Test]
    public function testHandleFormSubmissionTrueWhenSubmittedAndValidated(): void
    {
        $controller = new CoverageController();
        $controller->forceForm(new ControllerFormDouble(submitted: true, validated: true));

        self::assertTrue($controller->callHandleFormSubmission());
    }

    #[Test]
    public function testHandleFormSubmissionFalseWhenNotValidated(): void
    {
        $controller = new CoverageController();
        $controller->forceForm(new ControllerFormDouble(submitted: true, validated: false));

        self::assertFalse($controller->callHandleFormSubmission());
    }

    #[Test]
    public function testHandleFormSubmissionFalseWhenNoForm(): void
    {
        $controller = new CoverageController();

        self::assertFalse($controller->callHandleFormSubmission());
    }

    #[Test]
    public function testProcessFormSubmissionReturnsDataWhenValid(): void
    {
        $controller = new CoverageController();
        $controller->forceForm(new ControllerFormDouble(submitted: true, validated: true, data: ['a' => 1]));

        self::assertSame(['a' => 1], $controller->callProcessFormSubmission());
    }

    #[Test]
    public function testProcessFormSubmissionReturnsFalseWhenInvalid(): void
    {
        $controller = new CoverageController();
        $controller->forceForm(new ControllerFormDouble(submitted: false));

        self::assertFalse($controller->callProcessFormSubmission());
    }

    #[Test]
    public function testProcessFormCancelReflectsFormState(): void
    {
        $controller = new CoverageController();
        $controller->forceForm(new ControllerFormDouble(cancelled: true));

        self::assertTrue($controller->callProcessFormCancel());
    }

    #[Test]
    public function testProcessFormCancelFalseWhenNoForm(): void
    {
        $controller = new CoverageController();

        self::assertFalse($controller->callProcessFormCancel());
    }

    #[Test]
    public function testIsFormSubmittedReflectsFormState(): void
    {
        $controller = new CoverageController();
        $controller->forceForm(new ControllerFormDouble(submitted: true));

        self::assertTrue($controller->callIsFormSubmitted());
    }

    #[Test]
    public function testIsFormSubmittedFalseWhenNoForm(): void
    {
        $controller = new CoverageController();

        self::assertFalse($controller->callIsFormSubmitted());
    }

    #[Test]
    public function testRenderFormHtmlReturnsEmptyStringWhenNoForm(): void
    {
        $controller = new CoverageController();

        self::assertSame('', $controller->callRenderFormHtml());
    }

    #[Test]
    public function testRenderFormHtmlCapturesFormDisplayOutput(): void
    {
        $controller = new CoverageController();
        $controller->forceForm(new ControllerFormDouble(displayHtml: '<form-body>'));

        self::assertSame('<form-body>', $controller->callRenderFormHtml());
    }

    #[Test]
    public function testRenderFormHtmlWithNonObjectFormReturnsEmptyBuffer(): void
    {
        // A non-empty, non-object form passes the empty() guard but skips the
        // is_object() display() call, so the buffered output is empty.
        $controller = new CoverageController();
        $controller->forceForm('a-plain-string-form');

        self::assertSame('', $controller->callRenderFormHtml());
    }

    // =========================================================================
    // renderForm() + defaultRenderTarget()
    // =========================================================================

    #[Test]
    public function testDefaultRenderTargetIsHtml(): void
    {
        $controller = new CoverageController();

        self::assertSame(RenderTarget::Html, $controller->callDefaultRenderTarget());
    }

    #[Test]
    public function testRenderFormReturns500WhenRegistryMissing(): void
    {
        $controller = $this->makeController(new Request(), $this->makeContainer([]), new context(1));

        $response = $controller->callRenderForm($this->makeFormInterface());

        self::assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode());
    }

    #[Test]
    public function testRenderFormHtmlTargetWrapsBodyInPageLayout(): void
    {
        $registry = new RendererRegistry([$this->makeHtmlRenderer('<rendered-form>')]);
        $controller = $this->makeController(new Request(), $this->makeContainer([RendererRegistry::class => $registry]), new context(1));
        $controller->setPageUrl(new moodle_url('/form'));

        // Null target falls through to defaultRenderTarget() (HTML).
        $response = $controller->callRenderForm($this->makeFormInterface());

        self::assertStringContainsString('<rendered-form>', (string) $response->getContent());
        self::assertStringContainsString('[header]', (string) $response->getContent());
    }

    #[Test]
    public function testRenderFormPropsTargetProducesInertiaResponse(): void
    {
        $registry = new RendererRegistry([$this->makePropsRenderer(['field' => 'v'])]);
        $controller = $this->makeController(new Request(server: ['HTTP_X_INERTIA' => 'true']), $this->makeContainer([RendererRegistry::class => $registry]), new context(1));
        $controller->setPageUrl(new moodle_url('/form'));

        $response = $controller->callRenderForm($this->makeFormInterface(), RenderTarget::Props);

        self::assertInstanceOf(InertiaResponse::class, $response);
    }

    #[Test]
    public function testRenderWithAFrameworkFormFromSetFormRendersThePageWithoutTheForm(): void
    {
        $controller = $this->readyRenderController();
        $controller->setContainer($this->makeContainer([FormValidatorInterface::class => new CoverageFormValidator()]));
        $controller->setForm(CoverageFrameworkForm::class);

        $response = $controller->callRender('body-html');

        self::assertSame('[header]body-html[footer]', (string) $response->getContent());
    }

    #[Test]
    public function testRenderFormRendersAFrameworkFormFromSetFormOnce(): void
    {
        $registry = new RendererRegistry([$this->makeHtmlRenderer('<rendered-form>')]);
        $controller = $this->makeController(new Request(), $this->makeContainer([
            RendererRegistry::class => $registry,
            FormValidatorInterface::class => new CoverageFormValidator(),
        ]), new context(1));
        $controller->setPageUrl(new moodle_url('/form'));
        $controller->setForm(CoverageFrameworkForm::class);

        $form = $controller->exposeForm();
        self::assertInstanceOf(CoverageFrameworkForm::class, $form);
        $response = $controller->callRenderForm($form);

        self::assertSame(1, substr_count((string) $response->getContent(), '<rendered-form>'));
    }

    #[Test]
    #[DataProvider('moodleformHelpers')]
    public function testMoodleformHelpersRefuseAFrameworkFormWithHowToReadIt(string $helper): void
    {
        $controller = $this->makeController(new Request(), $this->makeContainer([FormValidatorInterface::class => new CoverageFormValidator()]), new context(1));
        $controller->setForm(CoverageFrameworkForm::class);

        $this->expectException(coding_exception::class);
        $this->expectExceptionMessage($helper . "() reads a Moodle moodleform, and the form set is the framework form '" . CoverageFrameworkForm::class . "'");

        match ($helper) {
            'isFormSubmitted' => $controller->callIsFormSubmitted(),
            'handleFormSubmission' => $controller->callHandleFormSubmission(),
            'processFormSubmission' => $controller->callProcessFormSubmission(),
            'processFormCancel' => $controller->callProcessFormCancel(),
        };
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function moodleformHelpers(): iterable
    {
        yield 'isFormSubmitted' => ['isFormSubmitted'];

        yield 'handleFormSubmission' => ['handleFormSubmission'];

        yield 'processFormSubmission' => ['processFormSubmission'];

        yield 'processFormCancel' => ['processFormCancel'];
    }

    // =========================================================================
    // resolveContext()
    // =========================================================================

    #[Test]
    public function testResolveContextKeepsExistingContext(): void
    {
        $controller = new CoverageController();
        $ctx = new context(11);
        $controller->setContext($ctx);

        $controller->callResolveContext();

        self::assertSame($ctx, $controller->getContext());
    }

    #[Test]
    public function testResolveContextUsesModuleContextFromCm(): void
    {
        $controller = new CoverageController();
        $controller->setCourse($this->makeCourse(5), (object) ['id' => 9]);

        $controller->callResolveContext();

        self::assertInstanceOf(context_module::class, $controller->getContext());
    }

    #[Test]
    public function testResolveContextUsesCourseContextFromCourse(): void
    {
        $controller = new CoverageController();
        $controller->setCourse($this->makeCourse(5));

        $controller->callResolveContext();

        self::assertInstanceOf(context_course::class, $controller->getContext());
    }

    #[Test]
    public function testResolveContextFallsBackToSystemContextTypeError(): void
    {
        // No context, course or cm → the else branch calls ContextSupport::system(),
        // whose stub returns a base core\context the wrapper's return type rejects.
        $controller = new CoverageController();

        $this->expectException(TypeError::class);
        $controller->callResolveContext();
    }

    // =========================================================================
    // setContext() / getContext()
    // =========================================================================

    #[Test]
    public function testSetContextWithNullFallsBackToSystemTypeError(): void
    {
        $controller = new CoverageController();

        $this->expectException(TypeError::class);
        $controller->setContext();
    }

    #[Test]
    public function testGetContextWithoutContextResolvesToSystemTypeError(): void
    {
        $controller = new CoverageController();

        $this->expectException(TypeError::class);
        $controller->getContext();
    }

    // =========================================================================
    // setupMoodlePage()
    // =========================================================================

    #[Test]
    public function testSetupMoodlePageAppliesSettingsAndNavbar(): void
    {
        $controller = $this->makeController(new Request(), $this->makeContainer([]), new context(1));
        $controller->setPageUrl(new moodle_url('/here'));
        $controller->setPageLayout('admin');
        $controller->setPageTitle('My title');
        $controller->setPageHeading('My heading');
        $controller->addPageNavbar(['Home', '/home']); // array item
        $controller->addPageNavbar('Bare label');       // string item

        $controller->callSetupMoodlePage();

        self::assertSame('admin', $this->page->calls['layout']);
        self::assertSame('My title', $this->page->calls['title']);
        self::assertSame('My heading', $this->page->calls['heading']);
        self::assertCount(2, $this->page->navbar->added);
        self::assertSame(['Home', '/home'], $this->page->navbar->added[0]);
        self::assertSame(['Bare label', null], $this->page->navbar->added[1]);
    }

    #[Test]
    public function testSetupMoodlePageRunsAdminExternalPageSetupWhenAdminSectionSet(): void
    {
        $controller = $this->makeController(new Request(), $this->makeContainer([]), new context(1));
        $controller->setPageUrl(new moodle_url('/admin/here'));
        $controller->forceAdminSection('mysection');

        $GLOBALS['__middag_test_admin_root'] = new class {
            public function locate(string $section, bool $strict = false): stdClass
            {
                return (object) ['path' => ['a', 'b', 'c', 'd']];
            }
        };

        $controller->callSetupMoodlePage();

        self::assertSame('mysection', $GLOBALS['__middag_test_admin_externalpage']);
    }

    // =========================================================================
    // getPageUrl()
    // =========================================================================

    #[Test]
    public function testGetPageUrlReturnsExistingMoodleUrl(): void
    {
        $controller = new CoverageController();
        $url = new moodle_url('https://moodle.test/set');
        $controller->setPageUrl($url);

        self::assertSame($url, $controller->callGetPageUrl());
    }

    #[Test]
    public function testGetPageUrlBuildsUrlFromString(): void
    {
        $controller = new CoverageController();
        $controller->setPageUrl('/some/path');

        $url = $controller->callGetPageUrl();

        self::assertInstanceOf(moodle_url::class, $url);
        self::assertStringContainsString('/some/path', $url->out(false));
    }

    #[Test]
    public function testGetPageUrlFallsBackToHomeWhenUnsetAndRouteResolutionFails(): void
    {
        // pageUrl null → setUrlFromRoute('index') → generateUrl()
        // throws (the controller has no container) → suppressed → home() fallback.
        $controller = new CoverageController();

        $url = $controller->callGetPageUrl();

        self::assertInstanceOf(moodle_url::class, $url);
        self::assertSame('/', $url->out(false));
    }

    // =========================================================================
    // setUrlFromRoute() + urlGenerator()
    // =========================================================================

    #[Test]
    public function testSetUrlFromRouteSetsPageUrlOnSuccess(): void
    {
        $controller = $this->makeController(new Request(), $this->routerContainer('https://moodle.test/generated'));

        $controller->setUrlFromRoute('some_route', ['id' => 1]);

        $url = $controller->callGetPageUrl();
        self::assertInstanceOf(moodle_url::class, $url);
        self::assertSame('https://moodle.test/generated', $url->out(false));
    }

    #[Test]
    public function testSetUrlFromRouteNullsPageUrlOnFailure(): void
    {
        // No booted kernel → urlGenerator throws → catch nulls pageUrl.
        $controller = new CoverageController();
        $controller->setPageUrl(new moodle_url('/pre-existing'));

        $controller->setUrlFromRoute('missing_route');

        self::assertNull($controller->exposePageUrl());
    }

    #[Test]
    public function testUrlGeneratorWrapsRouterOutputInMoodleUrl(): void
    {
        $controller = $this->makeController(new Request(), $this->routerContainer('https://moodle.test/gen'));

        $url = $controller->callUrlGenerator('route', ['a' => 1]);

        self::assertInstanceOf(moodle_url::class, $url);
        self::assertSame('https://moodle.test/gen', $url->out(false));
    }

    /**
     * Moodle puts `wwwroot` in front of a path, so a path that already carries
     * the subdirectory of the site must not reach it with that subdirectory.
     */
    #[Test]
    public function testUrlGeneratorGivesMoodleAPathBelowTheSite(): void
    {
        $previous = $GLOBALS['CFG'] ?? null;
        $GLOBALS['CFG'] = (object) ['wwwroot' => 'https://moodle.example/moodle'];

        try {
            $controller = $this->makeController(new Request(), $this->routerContainer('/moodle/local/example/index.php/gen'));

            self::assertSame('/local/example/index.php/gen', $controller->callUrlGenerator('route')->out(false));
        } finally {
            $GLOBALS['CFG'] = $previous;
        }
    }

    // =========================================================================
    // Response helpers: response / jsonResponse / isJson / isInertiaRequest
    // =========================================================================

    #[Test]
    public function testResponseReturnsJsonForArrayData(): void
    {
        $controller = $this->makeController(new Request(), $this->makeContainer([]));

        $response = $controller->callResponse(['a' => 1]);

        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertStringContainsString('"a":1', (string) $response->getContent());
    }

    #[Test]
    public function testResponseReturnsPlainResponseForScalarWhenNotJson(): void
    {
        $controller = new CoverageController();
        $controller->setRequest(new Request());

        $response = $controller->callResponse('plain text');

        self::assertNotInstanceOf(JsonResponse::class, $response);
        self::assertSame('plain text', (string) $response->getContent());
    }

    #[Test]
    public function testResponseReturnsJsonForScalarWhenRequestIsJson(): void
    {
        $controller = new CoverageController();
        $controller->setRequest(new Request(server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));

        $response = $controller->callResponse('data', 201);

        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(201, $response->getStatusCode());
    }

    #[Test]
    public function testJsonResponseBuildsJsonResponseWithStatus(): void
    {
        $controller = new CoverageController();

        $response = $controller->callJsonResponse(['k' => 'v'], 202);

        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(202, $response->getStatusCode());
    }

    #[Test]
    public function testIsJsonFalseWithoutRequest(): void
    {
        $controller = new CoverageController();

        self::assertFalse($controller->callIsJson());
    }

    #[Test]
    public function testIsJsonTrueForXmlHttpRequest(): void
    {
        $controller = new CoverageController();
        $controller->setRequest(new Request(server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));

        self::assertTrue($controller->callIsJson());
    }

    #[Test]
    public function testIsJsonTrueForAcceptJsonHeader(): void
    {
        $controller = new CoverageController();
        $controller->setRequest(new Request(server: ['HTTP_ACCEPT' => 'application/json']));

        self::assertTrue($controller->callIsJson());
    }

    #[Test]
    public function testIsJsonFalseForPlainRequest(): void
    {
        $controller = new CoverageController();
        $controller->setRequest(new Request(server: ['HTTP_ACCEPT' => 'text/html']));

        self::assertFalse($controller->callIsJson());
    }

    #[Test]
    public function testIsInertiaRequestFalseWithoutRequest(): void
    {
        $controller = new CoverageController();

        self::assertFalse($controller->callIsInertiaRequest());
    }

    #[Test]
    public function testIsInertiaRequestTrueWithHeader(): void
    {
        $controller = new CoverageController();
        $controller->setRequest(new Request(server: ['HTTP_X_INERTIA' => 'true']));

        self::assertTrue($controller->callIsInertiaRequest());
    }

    #[Test]
    public function testIsInertiaRequestFalseWithoutHeader(): void
    {
        $controller = new CoverageController();
        $controller->setRequest(new Request());

        self::assertFalse($controller->callIsInertiaRequest());
    }

    // =========================================================================
    // render() variants
    // =========================================================================

    #[Test]
    public function testRenderWrapsStringContentInPageLayout(): void
    {
        $controller = $this->readyRenderController();

        $response = $controller->callRender('body-html');

        self::assertSame('[header]body-html[footer]', (string) $response->getContent());
    }

    #[Test]
    public function testRenderUnwrapsResponseContent(): void
    {
        $controller = $this->readyRenderController();

        $response = $controller->callRender(new Response('inner-response'));

        self::assertStringContainsString('inner-response', (string) $response->getContent());
    }

    #[Test]
    public function testRenderUsesComponentRendererForRenderable(): void
    {
        $controller = $this->readyRenderController();

        $response = $controller->callRender(new ControllerRenderable(), 'local_example');

        self::assertStringContainsString('[rendered:', (string) $response->getContent());
    }

    #[Test]
    public function testRenderFromWidgetRendersWidget(): void
    {
        $controller = $this->readyRenderController();

        $response = $controller->callRenderFromWidget('SomeWidget', ['x' => 1]);

        self::assertStringContainsString('[rendered:', (string) $response->getContent());
    }

    #[Test]
    public function testRenderFromRendererRendersWidget(): void
    {
        $controller = $this->readyRenderController();

        $response = $controller->callRenderFromRenderer(new ControllerRenderable());

        self::assertStringContainsString('[rendered:', (string) $response->getContent());
    }

    #[Test]
    public function testRenderFromTemplateRendersTemplate(): void
    {
        $controller = $this->readyRenderController();

        $response = $controller->callRenderFromTemplate('local_example/tpl', ['a' => 1]);

        self::assertStringContainsString('[tpl:local_example/tpl]', (string) $response->getContent());
    }

    // =========================================================================
    // inertia() / inertiaLocation() / inertiaRedirect()
    // =========================================================================

    #[Test]
    public function testInertiaReturnsThePageUnconvertedForTheFrameworkListener(): void
    {
        $controller = $this->readyRenderController(new Request(server: ['HTTP_X_INERTIA' => 'true']));

        self::assertInstanceOf(InertiaResponse::class, $controller->callInertia('Dashboard', ['p' => 1]));
    }

    #[Test]
    public function testInertiaLocationReturnsRedirectResponse(): void
    {
        $controller = new CoverageController();

        $response = $controller->callInertiaLocation('some_route', ['id' => 1]);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/resolved/some_route', $response->getTargetUrl());
    }

    #[Test]
    public function testInertiaRedirectReturnsSeeOtherRedirect(): void
    {
        $controller = new CoverageController();

        $response = $controller->callInertiaRedirect('other_route');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/resolved/other_route', $response->getTargetUrl());
    }

    // =========================================================================
    // errorPage()
    // =========================================================================

    #[Test]
    public function testErrorPageRendersNotificationWithStatus(): void
    {
        $controller = $this->readyRenderController();

        ob_start();
        $response = $controller->callErrorPage('Something broke');
        ob_end_clean();

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertStringContainsString('[notify:Something broke]', (string) $response->getContent());
    }

    #[Test]
    public function testErrorPageAppendsEscapedDebugOutput(): void
    {
        $controller = $this->makeController(
            new Request(query: ['debug_output' => '<b>trace</b>']),
            $this->makeContainer([]),
            new context(1),
        );
        $controller->setPageUrl(new moodle_url('/err'));

        ob_start();
        $response = $controller->callErrorPage('Broke', 422);
        ob_end_clean();

        self::assertSame(422, $response->getStatusCode());
        $content = (string) $response->getContent();
        self::assertStringContainsString('<pre>', $content);
        self::assertStringContainsString('&lt;b&gt;trace&lt;/b&gt;', $content);
    }

    #[Test]
    public function testErrorPageReadsDebugOutputFromTheBody(): void
    {
        $controller = $this->makeController(
            new Request(request: ['debug_output' => 'body trace']),
            $this->makeContainer([]),
            new context(1),
        );
        $controller->setPageUrl(new moodle_url('/err'));

        ob_start();
        $response = $controller->callErrorPage('Broke', 422);
        ob_end_clean();

        self::assertStringContainsString('<pre>body trace</pre>', (string) $response->getContent());
    }

    #[Test]
    public function testErrorPagePrefersTheRouteAttributeOverTheQuery(): void
    {
        $controller = $this->makeController(
            new Request(query: ['debug_output' => 'query trace'], attributes: ['debug_output' => 'attribute trace']),
            $this->makeContainer([]),
            new context(1),
        );
        $controller->setPageUrl(new moodle_url('/err'));

        ob_start();
        $response = $controller->callErrorPage('Broke', 422);
        ob_end_clean();

        $content = (string) $response->getContent();
        self::assertStringContainsString('<pre>attribute trace</pre>', $content);
        self::assertStringNotContainsString('query trace', $content);
    }

    // =========================================================================
    // redirect() / redirectToRoute()
    // =========================================================================

    #[Test]
    public function testRedirectFromMoodleUrl(): void
    {
        $controller = new CoverageController();

        $response = $controller->callRedirect(new moodle_url('/target'), 301);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/target', $response->getTargetUrl());
        self::assertSame(301, $response->getStatusCode());
    }

    #[Test]
    public function testRedirectFromString(): void
    {
        $controller = new CoverageController();

        $response = $controller->callRedirect('/plain');

        self::assertSame('/plain', $response->getTargetUrl());
        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
    }

    #[Test]
    public function testRedirectToRouteResolvesFirstCandidate(): void
    {
        $controller = $this->makeController(new Request(), $this->routerContainer('https://moodle.test/route'));

        $response = $controller->callRedirectToRoute('dashboard', ['id' => 5]);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('https://moodle.test/route', $response->getTargetUrl());
    }

    #[Test]
    public function testRedirectToRouteOfAnUnknownRouteThrows(): void
    {
        // No fallback route and no fallback URL: the router's exception reaches the caller.
        $controller = $this->makeController(new Request(), $this->routerContainer('https://moodle.test/route'));

        $this->expectException(RouteNotFoundException::class);

        $controller->callRedirectToRoute('unknown');
    }

    #[Test]
    public function testRedirectToRouteWithoutAContainerSaysWhatToDo(): void
    {
        $controller = new CoverageController();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('has no container set');

        $controller->callRedirectToRoute('dashboard');
    }

    // =========================================================================
    // container()
    // =========================================================================

    #[Test]
    public function testContainerReturnsTheInjectedContainer(): void
    {
        $container = $this->makeContainer([]);
        $controller = new CoverageController();
        $controller->setContainer($container);

        self::assertSame($container, $controller->callContainer());
    }

    #[Test]
    public function testContainerSaysWhatToDoWhenItWasNeverSet(): void
    {
        $controller = new CoverageController();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('has no container set');

        $controller->callContainer();
    }

    #[Test]
    public function testTheControllerHasNoGetService(): void
    {
        self::assertFalse(method_exists(AbstractController::class, 'getService'));
    }

    // =========================================================================
    // Fixtures & helpers
    // =========================================================================

    private function makeController(Request $request, ContainerInterface $container, ?context $context = null): CoverageController
    {
        $controller = new CoverageController();
        $controller->setRequest($request);
        $controller->setContainer($container);
        if ($context instanceof context) {
            $controller->setContext($context);
        }

        return $controller;
    }

    /**
     * A controller wired for the full render() runtime: empty container, request,
     * an explicit context (so resolveContext skips ContextSupport::system()) and a
     * pre-set page URL (so getPageUrl skips the router).
     */
    private function readyRenderController(?Request $request = null): CoverageController
    {
        $controller = $this->makeController($request ?? new Request(), $this->makeContainer([]), new context(1));
        $controller->setPageUrl(new moodle_url('/page'));
        $controller->setHostComponent(MoodleHostContext::fromComponent('local_example'));

        return $controller;
    }

    /**
     * @param array<string, mixed> $services
     */
    private function makeContainer(array $services): ContainerInterface
    {
        return new class($services) implements ContainerInterface {
            /** @param array<string, mixed> $services */
            public function __construct(private array $services) {}

            public function get(string $id): mixed
            {
                if (!array_key_exists($id, $this->services)) {
                    throw new class('not found') extends RuntimeException implements NotFoundExceptionInterface {};
                }

                return $this->services[$id];
            }

            public function has(string $id): bool
            {
                return array_key_exists($id, $this->services);
            }
        };
    }

    private function makeCourse(int $id): object
    {
        return new readonly class($id) {
            public function __construct(private int $id) {}

            public function get_id(): int
            {
                return $this->id;
            }
        };
    }

    private function makeFormInterface(): FormInterface
    {
        return new class implements FormInterface {
            public function schema(): array
            {
                return [];
            }

            public function hydrate(array $input): void {}

            public function validate(): void {}

            public function isSubmittedAndValid(): bool
            {
                return false;
            }

            public function validated(): array
            {
                return [];
            }

            public function errors(): array
            {
                return [];
            }

            public function state(): FormState
            {
                throw new RuntimeException('unused in coverage');
            }
        };
    }

    private function makeHtmlRenderer(string $body): FormRendererInterface
    {
        return new readonly class($body) implements FormRendererInterface {
            public function __construct(private string $body) {}

            public static function target(): RenderTarget
            {
                return RenderTarget::Html;
            }

            public function render(FormInterface $form): RendererOutput
            {
                return RendererOutput::html(RenderTarget::Html, $this->body);
            }
        };
    }

    private function makePropsRenderer(array $props): FormRendererInterface
    {
        return new readonly class($props) implements FormRendererInterface {
            /** @param array<string, mixed> $props */
            public function __construct(private array $props) {}

            public static function target(): RenderTarget
            {
                return RenderTarget::Props;
            }

            public function render(FormInterface $form): RendererOutput
            {
                return RendererOutput::props(RenderTarget::Props, $this->props);
            }
        };
    }

    /**
     * A container that holds a URL generator answering `$generatedUrl`: the
     * one the router is bound as in a plugin.
     */
    private function routerContainer(string $generatedUrl): ContainerInterface
    {
        $generator = new class($generatedUrl) implements UrlGeneratorInterface {
            private RequestContext $context;

            public function __construct(private readonly string $generatedUrl)
            {
                $this->context = new RequestContext();
            }

            public function setContext(RequestContext $context): void
            {
                $this->context = $context;
            }

            public function getContext(): RequestContext
            {
                return $this->context;
            }

            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                if ($name === 'unknown') {
                    throw new RouteNotFoundException('No route "unknown".');
                }

                return $this->generatedUrl;
            }
        };

        return $this->makeContainer([UrlGeneratorInterface::class => $generator]);
    }

    private function makePage(): object
    {
        return new class {
            /** @var array<string, mixed> */
            public array $calls = [];

            public object $navbar;

            public object $requires;

            public mixed $settingsnav = null;

            public function __construct()
            {
                $this->navbar = new class {
                    /** @var array<int, array{0: string, 1: mixed}> */
                    public array $added = [];

                    /** @var array<int, mixed> */
                    public array $ignored = [];

                    public function add(string $text, mixed $action = null): void
                    {
                        $this->added[] = [$text, $action];
                    }

                    public function ignore_active(mixed $value = true): void
                    {
                        $this->ignored[] = $value;
                    }
                };

                $this->requires = new class {
                    public function js_amd_inline(string $code): void {}
                };
            }

            public function set_context(object $context): void
            {
                $this->calls['context'] = $context;
            }

            public function set_pagelayout(string $layout): void
            {
                $this->calls['layout'] = $layout;
            }

            public function set_title(string $title): void
            {
                $this->calls['title'] = $title;
            }

            public function set_heading(string $heading): void
            {
                $this->calls['heading'] = $heading;
            }

            public function set_url(mixed $url): void
            {
                $this->calls['url'] = $url;
            }

            public function get_renderer(string $component): renderer_base
            {
                return new class extends renderer_base {
                    public function render(object $renderable): string
                    {
                        return '[rendered:' . $renderable::class . ']';
                    }
                };
            }
        };
    }

    private function makeOutput(): object
    {
        return new class {
            public function header(): string
            {
                return '[header]';
            }

            public function footer(): string
            {
                return '[footer]';
            }

            public function notification(string $message, string $type = 'notifyinfo'): string
            {
                return '[notify:' . $message . ']';
            }

            public function render_from_template(string $templatename, array $context): string
            {
                return '[tpl:' . $templatename . ']';
            }
        };
    }
}

/**
 * Concrete controller exposing AbstractController's protected surface for tests.
 *
 * @internal
 */
class CoverageController extends AbstractController
{
    public function callHandleFormSubmission(): bool
    {
        return $this->handleFormSubmission();
    }

    public function callProcessFormSubmission(): mixed
    {
        return $this->processFormSubmission();
    }

    public function callProcessFormCancel(): bool
    {
        return $this->processFormCancel();
    }

    public function callIsFormSubmitted(): bool
    {
        return $this->isFormSubmitted();
    }

    public function callRenderFormHtml(): string
    {
        return $this->renderFormHtml();
    }

    public function callRenderForm(FormInterface $form, ?RenderTarget $target = null): InertiaResponse|Response
    {
        return $this->renderForm($form, $target);
    }

    public function callDefaultRenderTarget(): RenderTarget
    {
        return $this->defaultRenderTarget();
    }

    public function callResolveContext(): void
    {
        $this->resolveContext();
    }

    public function callSetupMoodlePage(): void
    {
        $this->setupMoodlePage();
    }

    public function callGetPageUrl(): moodle_url
    {
        return $this->getPageUrl();
    }

    public function callResponse(mixed $data, int $status = Response::HTTP_OK): JsonResponse|Response
    {
        return $this->response($data, $status);
    }

    public function callJsonResponse(mixed $data, int $status = Response::HTTP_OK): JsonResponse
    {
        return $this->jsonResponse($data, $status);
    }

    public function callIsJson(): bool
    {
        return $this->isJson();
    }

    public function callIsInertiaRequest(): bool
    {
        return $this->isInertiaRequest();
    }

    public function callRender(object|string $content = '', ?string $component = null): Response
    {
        return $this->render($content, $component);
    }

    public function callRenderFromWidget(string $widget, array $props = [], ?string $component = null): Response
    {
        return $this->renderFromWidget(widget: $widget, props: $props, component: $component);
    }

    public function callRenderFromRenderer(renderable $widget, ?string $component = null): Response
    {
        return $this->renderFromRenderer($widget, $component);
    }

    public function callRenderFromTemplate(string $templatename, array $context = []): Response
    {
        return $this->renderFromTemplate($templatename, $context);
    }

    public function callInertia(string $component, array $props = []): InertiaResponse
    {
        return $this->inertia($component, $props);
    }

    public function callInertiaLocation(string $route, array $params = []): RedirectResponse|Response
    {
        return $this->inertiaLocation($route, $params);
    }

    public function callInertiaRedirect(string $route, array $params = []): RedirectResponse
    {
        return $this->inertiaRedirect($route, $params);
    }

    public function callErrorPage(string $message, int $status = Response::HTTP_BAD_REQUEST): Response
    {
        return $this->errorPage($message, $status);
    }

    public function callUrlGenerator(string $route, array $parameters = []): moodle_url
    {
        return $this->urlGenerator($route, $parameters);
    }

    public function callRedirect(moodle_url|string $url, int $status = Response::HTTP_FOUND): RedirectResponse
    {
        return $this->redirect($url, $status);
    }

    public function callRedirectToRoute(string $route, array $parameters = [], int $status = Response::HTTP_FOUND): RedirectResponse
    {
        return $this->redirectToRoute($route, $parameters, $status);
    }

    public function callContainer(): ContainerInterface
    {
        return $this->container();
    }

    public function forceForm(mixed $form): void
    {
        $this->form = $form;
    }

    public function exposeForm(): mixed
    {
        return $this->form;
    }

    public function forceAdminSection(string $section): void
    {
        $this->adminSection = $section;
    }

    public function exposePageUrl(): mixed
    {
        return $this->pageUrl;
    }

    public function exposeHandled(): bool
    {
        return $this->handled;
    }
}

/**
 * Variant overriding the configureRoute() hook to record that setForm()
 * invoked preHandle() (setForm() now always calls preHandle() before building the form).
 *
 * @internal
 */
class PreHandleCoverageController extends CoverageController
{
    public bool $preHandleRan = false;

    protected function configureRoute(): void
    {
        $this->preHandleRan = true;
    }
}

/**
 * Configures its route in the hook and counts how often the hook runs.
 *
 * @internal
 */
class ConfiguringCoverageController extends CoverageController
{
    public int $configured = 0;

    protected function configureRoute(): void
    {
        ++$this->configured;
    }
}

/**
 * Recording form double covering the form-state predicates.
 *
 * @internal
 */
class ControllerFormDouble
{
    public function __construct(
        private readonly bool $submitted = false,
        private readonly bool $validated = false,
        private readonly bool $cancelled = false,
        private readonly mixed $data = null,
        private readonly string $displayHtml = '',
    ) {}

    public function is_submitted(): bool
    {
        return $this->submitted;
    }

    public function is_validated(): bool
    {
        return $this->validated;
    }

    public function is_cancelled(): bool
    {
        return $this->cancelled;
    }

    public function get_data(): mixed
    {
        return $this->data;
    }

    public function display(): void
    {
        echo $this->displayHtml;
    }
}

/**
 * Instantiable form class for the setForm(string) branch (new $form(null, $params)).
 *
 * @internal
 */
class DummyFormForController extends moodleform
{
    public function definition(): void {}
}

/**
 * Minimal renderable for render()'s renderable+component branch.
 *
 * @internal
 */
class ControllerRenderable implements renderable {}

/**
 * A framework form for the setForm() paths of the controller.
 *
 * @internal
 */
final class CoverageFrameworkForm extends AbstractForm
{
    public function schema(): array
    {
        return [];
    }
}

/**
 * A form validator that finds no error.
 *
 * @internal
 */
final class CoverageFormValidator implements FormValidatorInterface
{
    public function validate(array $schema, array $values): array
    {
        return [];
    }
}
