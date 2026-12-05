<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Controller;

use core\context;
use core\exception\coding_exception;
use core\exception\moodle_exception;
use core\output\renderable;
use core\url as moodle_url;
use Exception;
use LogicException;
use Middag\Framework\Form\Renderer\RendererRegistry;
use Middag\Framework\Http\Inertia\InertiaAdapter;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Http\Contract\MoodleControllerInterface;
use Middag\Moodle\Output\Widget;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Runtime\MoodleHostContext;
use Middag\Moodle\Shared\Util\Debug;
use Middag\Moodle\Support\ContextSupport;
use Middag\Moodle\Support\LangSupport;
use Middag\Moodle\Support\OutputSupport;
use Middag\Moodle\Support\PageSupport;
use Middag\Moodle\Support\UrlSupport;
use Middag\Ui\Form\Contract\FormInterface;
use Middag\Ui\Shared\Enum\RenderTarget;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * Base Controller.
 *
 * Provides common functionality for all controllers:
 * - Dependency Injection Container access.
 * - Moodle page setup and the course enrolment check.
 * - Form handling.
 * - Response helpers (HTML, JSON, Redirects).
 *
 * The base carries no access step: login, capability and CSRF are decided by
 * the framework's access gate from `#[Auth]`, `#[Csrf]` and `#[Sesskey]`
 * before the controller runs. {@see self::preHandle()} carries only the
 * course and enrolment check of `require_login($course, $cm)`.
 *
 * @api
 *
 * @see MoodleControllerInterface
 */
abstract class AbstractController implements MoodleControllerInterface
{
    // =========================================================================
    // Properties
    // =========================================================================

    /**
     * Per-request state that is restored when the controller is bound to
     * another request: the course of the enrolment check, the handled mark,
     * the form and the page settings.
     *
     * @var list<string>
     */
    private const array REQUEST_STATE = [
        'course',
        'cm',
        'handled',
        'form',
        'formparams',
        'context',
        'pageLayout',
        'pageTitle',
        'pageHeading',
        'pageUrl',
        'pageNavbar',
        'adminSection',
    ];

    protected ContainerInterface $container;

    protected ?Request $request = null;

    /** @var array<string, mixed> Query parameters */
    protected array $params = [];

    /** @var array<string, mixed> POST/JSON payload */
    protected array $payload = [];

    // --- Enrolment check ---

    /** The course of the enrolment check of {@see self::preHandle()}; null runs none. */
    protected mixed $course = null;

    /** The course module of the enrolment check, with {@see self::$course}. */
    protected mixed $cm = null;

    protected bool $handled = false;

    // --- Forms (from former interacts_with_forms) ---

    protected object|string|null $form = null;

    protected mixed $formparams = null;

    // --- Page (from former interacts_with_page) ---

    /** @var null|context Stores the Moodle context */
    protected ?context $context = null;

    protected string $pageLayout = 'standard';

    protected string $pageTitle = 'Default title';

    protected string $pageHeading = 'Default heading';

    protected moodle_url|string|null $pageUrl = null;

    protected array $pageNavbar = [];

    protected string $adminSection = '';

    /** The component of the product that owns the controller, set by autowiring. */
    private ?HostComponentContextInterface $hostComponent = null;

    /**
     * The request preHandle() last passed for, compared by identity: the checks
     * are skipped only for that same Request object.
     */
    private ?Request $preHandledRequest = null;

    /**
     * The values of {@see self::REQUEST_STATE} when the controller was first
     * bound to a request, before any route set its flags: the property
     * defaults and whatever the constructor set.
     *
     * @var null|array<string, mixed>
     */
    private ?array $requestBaseline = null;

    // =========================================================================
    // Container & Request
    // =========================================================================

    /**
     * Set the container for dependency injection.
     * Called automatically by the HttpKernel during resolution.
     *
     * @param ContainerInterface $container the service container
     */
    public function setContainer(ContainerInterface $container): void
    {
        $this->container = $container;
        $this->initializeRequest();
    }

    /**
     * Receive the component context of the product that owns the controller.
     */
    #[Required]
    public function setHostComponent(HostComponentContextInterface $hostComponent): void
    {
        $this->hostComponent = $hostComponent;
    }

    /**
     * Inject the current HTTP request instance.
     *
     * A controller can be shared across requests (one container service, a
     * long-lived process). Binding it to another Request object restores the
     * per-request state to what it was before the first route configured it:
     * the course that configureRoute() sets, the handled mark, the form and
     * the page settings. preHandle() then runs again for the new request.
     * Binding the same Request object again changes nothing.
     *
     * @param Request $request current request to hydrate controller state
     */
    public function setRequest(Request $request): void
    {
        if ($this->request instanceof Request && $this->request !== $request) {
            $this->restoreRequestState();
        }

        $this->request = $request;
        $this->initializeRequest();
    }

    /**
     * Start a route dispatch: restore the per-request state and forget which
     * request preHandle() passed for, even when the Request object is the same.
     *
     * One Request object dispatched twice (an internal forward to another
     * action of a shared controller) runs configureRoute() and the enrolment
     * check of the second route instead of reusing the first one's.
     *
     * @internal called by the kernel, not by actions
     */
    public function beginRoute(): void
    {
        $this->restoreRequestState();
    }

    // =========================================================================
    // Lifecycle
    // =========================================================================

    /**
     * Lifecycle Hook: resolve the context and set up the Moodle page.
     *
     * Login, capability and CSRF are decided by the framework's access gate
     * before the controller runs; this method decides no access.
     */
    public function handle(): void
    {
        if ($this->handled) {
            return;
        }
        $this->handled = true;

        $this->resolveContext();
        $this->setupMoodlePage();
    }

    /**
     * Lifecycle hook run by the adapter's pre-handle listener on
     * `kernel.controller` at priority 40, after the access gate (128) and the
     * route middleware (64), before the arguments and the action.
     *
     * It runs {@see self::configureRoute()}, then the course and enrolment
     * check of `require_login($course, $cm)` when the route named a course
     * with {@see self::setCourse()}, then {@see self::completeRoute()}. It
     * decides nothing that the gate decides: there is no login, capability or
     * CSRF flag on the controller.
     */
    final public function preHandle(): void
    {
        if (!$this->request instanceof Request) {
            $this->initializeRequest();
        }

        // Once per request: only the same Request object skips the step.
        if ($this->preHandledRequest === $this->request) {
            return;
        }

        $this->configureRoute();

        if ($this->course !== null) {
            require_login($this->course, false, $this->cm);
        }

        $this->completeRoute();

        $this->preHandledRequest = $this->request;
    }

    /**
     * Name the course, and optionally the course module, whose enrolment
     * {@see self::preHandle()} checks with `require_login($course, $cm)`.
     * Call it from {@see self::configureRoute()}.
     */
    public function setCourse(mixed $course, mixed $cm = null): void
    {
        $this->course = $course;
        $this->cm = $cm;
    }

    // =========================================================================
    // Forms (inlined from former interacts_with_forms)
    // =========================================================================

    /**
     * Set the form for the controller to handle.
     *
     * @param object|string $form       Class string or instance
     * @param mixed         $formparams Parameters for the form constructor
     *
     * @throws coding_exception
     * @throws moodle_exception
     */
    public function setForm(object|string $form, mixed $formparams = null): void
    {
        if (is_string($form)) {
            if (!class_exists($form)) {
                throw new coding_exception(sprintf("The form class '%s' does not exist.", $form));
            }
        } elseif (!is_object($form)) {
            throw new coding_exception('Invalid form provided. Must be an object or a class string.');
        }

        // The route's setup runs before the form is built: preHandle() runs
        // configureRoute(), the enrolment check and completeRoute(). It runs
        // once per request, so after the kernel ran it this call does nothing.
        $this->preHandle();

        $this->form = is_object($form) ? $form : new $form(null, $formparams);
        $this->formparams = $formparams;
    }

    // =========================================================================
    // Page (inlined from former interacts_with_page)
    // =========================================================================

    /**
     * Set the context for the controller.
     */
    public function setContext(?context $context = null): void
    {
        $this->context = $context ?? ContextSupport::system();
    }

    /**
     * Get the resolved context (defaults to system).
     */
    public function getContext(): context
    {
        return $this->context ?? ContextSupport::system();
    }

    /**
     * Set the page URL.
     */
    public function setPageUrl(moodle_url|string $url): void
    {
        $this->pageUrl = $url;
    }

    /**
     * Set Moodle page layout.
     */
    public function setPageLayout(string $layout): void
    {
        $this->pageLayout = $layout;
    }

    /**
     * Set page title.
     */
    public function setPageTitle(string $title): void
    {
        $this->pageTitle = $title;
    }

    /**
     * Set page heading.
     */
    public function setPageHeading(string $heading): void
    {
        $this->pageHeading = $heading;
    }

    /**
     * Add an item to the page navbar trail.
     */
    public function addPageNavbar(array|string $item): void
    {
        $this->pageNavbar[] = $item;
    }

    /**
     * Helper to set URL from route name.
     */
    public function setUrlFromRoute(string $route, array $parameters = [], int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH): void
    {
        try {
            $url = $this->urlGenerator($route, $parameters, $referenceType);
            $this->setPageUrl($url);
        } catch (Exception) {
            $this->pageUrl = null;
        }
    }

    /**
     * Clear the subclass's own per-request state. Runs when the controller is
     * bound to another Request object and when the kernel starts a route,
     * after the base restored its route flags, page settings and form.
     *
     * Extend it, and call the parent, instead of wrapping setRequest(): a
     * setRequest() override that sets flags before the parent call loses them
     * to the reset. A route's flags belong in configureRoute().
     */
    protected function resetRequestState(): void {}

    /**
     * Configure the route before the enrolment check runs: set the course,
     * the context or page settings here.
     */
    protected function configureRoute(): void {}

    /**
     * Run after the enrolment check, before the action.
     *
     * @internal
     */
    protected function completeRoute(): void {}

    /**
     * The container, or an error that says what to do about its absence.
     *
     * `$container` is typed with no default, so before `setContainer()` it is not
     * null — it is uninitialized, and reading it raises `Typed property
     * Middag\Moodle\Http\Controller\AbstractController::$container must not be
     * accessed before initialization`. That message names a property and stops
     * there. Whoever reads it built the controller by hand instead of letting the
     * router resolve it, and the one thing they need told is that the container was
     * never handed over.
     *
     * The property keeps its non-nullable type on purpose: subclasses reach for
     * `$this->container` directly, and widening it to `?ContainerInterface` would
     * make every one of those reads possibly-null for static analysis without
     * making a single one of them safer.
     *
     * @throws MoodleConfigurationException when the controller was built outside the router
     */
    protected function container(): ContainerInterface
    {
        if (!isset($this->container)) {
            throw new MoodleConfigurationException(sprintf(
                '%s has no service container: it was constructed outside the router, which is what calls '
                . 'setContainer(). Resolve it through the router, or call setContainer() before using it.',
                static::class,
            ));
        }

        return $this->container;
    }

    /**
     * Check if the bound form was submitted and validated.
     */
    protected function handleFormSubmission(): bool
    {
        return is_object($this->form) && $this->form->is_submitted() && $this->form->is_validated();
    }

    /**
     * Return submitted form data when valid, otherwise false.
     */
    protected function processFormSubmission(): mixed
    {
        if ($this->handleFormSubmission()) {
            return $this->form->get_data();
        }

        return false;
    }

    /**
     * Determine if the form has been cancelled.
     */
    protected function processFormCancel(): bool
    {
        if (is_object($this->form)) {
            return $this->form->is_cancelled();
        }

        return false;
    }

    /**
     * Check if the form was submitted (regardless of validation).
     */
    protected function isFormSubmitted(): bool
    {
        return is_object($this->form) && $this->form->is_submitted();
    }

    /**
     * Internal helper to render the form and return HTML.
     */
    protected function renderFormHtml(): string
    {
        if (empty($this->form)) {
            return '';
        }

        ob_start();
        if (is_object($this->form)) {
            $this->form->display();
        }

        return ob_get_clean();
    }

    /**
     * Render a FormInterface instance using the appropriate renderer adapter.
     *
     * Selects the renderer via RendererRegistry based on the given RenderTarget
     * (defaults to the controller's default target, which is HTML).
     * For the PROPS target, delegates to inertia() to produce a proper SPA response.
     * For the HTML target, wraps the rendered HTML in the standard Moodle page layout.
     *
     * @param FormInterface     $form   the hydrated (and optionally validated) form
     * @param null|RenderTarget $target override the default render target
     *
     * @return Response
     *
     * @throws moodle_exception
     */
    protected function renderForm(FormInterface $form, ?RenderTarget $target = null): Response
    {
        $target ??= $this->defaultRenderTarget();

        /** @var null|RendererRegistry $registry */
        $registry = $this->getService(RendererRegistry::class);

        if ($registry === null) {
            // Graceful degradation: RendererRegistry not registered in container.
            return new Response('', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $output = $registry->get($target)->render($form);

        if ($target === RenderTarget::Props) {
            return $this->inertia('FormPage', $output->props);
        }

        // HTML: wrap rendered HTML body in standard Moodle page layout.
        return $this->render($output->body);
    }

    /**
     * Returns the default render target for render_form().
     *
     * Subclasses may override this to change the default (e.g. PROPS for SPA controllers).
     */
    protected function defaultRenderTarget(): RenderTarget
    {
        return RenderTarget::Html;
    }

    /**
     * Resolves the context if null, based on course/cm properties.
     */
    protected function resolveContext(): void
    {
        if (is_null($this->context)) {
            if (!empty($this->cm)) {
                $this->setContext(ContextSupport::module((int) $this->cm->id));
            } elseif (!empty($this->course)) {
                $this->setContext(ContextSupport::course($this->course->get_id()));
            } else {
                $this->setContext(ContextSupport::system());
            }
        }
    }

    /**
     * Apply all settings to the global $PAGE object.
     *
     * @throws coding_exception|moodle_exception
     */
    protected function setupMoodlePage(): void
    {
        $this->resolveContext();

        if ($this->adminSection !== '' && $this->adminSection !== '0') {
            PageSupport::adminExternalpageSetup($this->adminSection);
        }

        PageSupport::setContext($this->getContext());
        PageSupport::setPagelayout($this->pageLayout);
        PageSupport::setTitle($this->pageTitle);
        PageSupport::setHeading($this->pageHeading);
        PageSupport::setUrl($this->getPageUrl());

        foreach ($this->pageNavbar as $item) {
            if (is_array($item)) {
                PageSupport::navbarAdd($item[0] ?? '', $item[1] ?? null);
            } else {
                PageSupport::navbarAdd($item);
            }
        }

        if ($this->adminSection !== '' && $this->adminSection !== '0') {
            PageSupport::adminLoadNavigation($this->adminSection);
        }
    }

    /**
     * Get the Moodle page URL, resolving defaults when needed.
     *
     * @throws moodle_exception
     */
    protected function getPageUrl(): moodle_url
    {
        if ($this->pageUrl === null) {
            try {
                $this->setUrlFromRoute('index');
            } catch (Exception) {
                // Intentionally suppressed: 'index' route may not exist; falls through to other URL resolution.
            }
        }

        if (is_string($this->pageUrl) && ($this->pageUrl !== '' && $this->pageUrl !== '0')) {
            return UrlSupport::get($this->pageUrl);
        }

        if ($this->pageUrl instanceof moodle_url) {
            return $this->pageUrl;
        }

        return UrlSupport::home();
    }

    // =========================================================================
    // Response helpers
    // =========================================================================
    /**
     * Return a generic response based on the provided data and status code.
     *
     * @param mixed $data   Data to return
     * @param int   $status HTTP status code (default is 200)
     */
    protected function response(mixed $data, int $status = Response::HTTP_OK): JsonResponse|Response
    {
        if (is_array($data) || $this->isJson()) {
            return $this->jsonResponse($data, $status);
        }

        return new Response((string) $data, $status);
    }

    /**
     * Return a JSON response.
     *
     * @param mixed $data   Data to return
     * @param int   $status HTTP status code (default is 200)
     *
     * @return JsonResponse
     */
    protected function jsonResponse(mixed $data, int $status = Response::HTTP_OK): JsonResponse
    {
        return new JsonResponse($data, $status);
    }

    /**
     * Check if the request expects a JSON response.
     *
     * @return bool
     */
    protected function isJson(): bool
    {
        if (!$this->request instanceof Request) {
            return false;
        }

        if ($this->request->isXmlHttpRequest()) {
            return true;
        }

        $accept = (string) $this->request->headers->get('Accept', '');

        return str_contains($accept, 'application/json');
    }

    /**
     * Check if the incoming request is an Inertia navigation.
     */
    protected function isInertiaRequest(): bool
    {
        return $this->request instanceof Request && $this->request->headers->get('X-Inertia') === 'true';
    }

    /**
     * Render a Moodle view (HTML response) or widget.
     *
     * @param object|string $content   the content or widget to render
     * @param null|string   $component optional component name for rendering widgets
     *
     * @return Response
     *
     * @throws moodle_exception
     */
    protected function render(object|string $content = '', ?string $component = null): Response
    {
        // Ensure page is setup before rendering
        $this->handle(); // Process login, permissions, and set the page context

        // Output Moodle's page header and content.
        $output = OutputSupport::header(true);

        if ($content instanceof renderable && $component !== null) {
            $renderer = PageSupport::getRenderer($component);
            $output .= $renderer->render($content);
        } elseif ($content instanceof Response) {
            $output .= $content->getContent();
        } else {
            $output .= $content;
        }

        // Append any forms managed by the trait
        $output .= $this->renderFormHtml();

        $output .= OutputSupport::footer(true);

        return new Response($output);
    }

    /**
     * Render a widget using a Moodle renderer.
     *
     * @param string      $widget    name of the front-end widget the plugin's launcher AMD module mounts
     * @param array       $props     props passed to the widget
     * @param null|string $component The component to use with the renderer
     *
     * @return Response
     *
     * @throws moodle_exception
     */
    protected function renderFromWidget(string $widget, array $props = [], ?string $component = null): Response
    {
        $component ??= $this->hostComponent()->componentName();

        return $this->render(new Widget($widget, $component, $props), $component);
    }

    /**
     * Generates an Inertia response for the specified component and props.
     *
     * @param string $component the name of the Inertia component to render
     * @param array  $props     an associative array of properties to pass to the component
     *
     * @return Response the generated response, either JSON for SPA requests or wrapped in Moodle layout for initial visits
     *
     * @throws moodle_exception
     */
    protected function inertia(string $component, array $props = []): Response
    {
        // Guarantees auth and page setup on all paths (initial visit and SPA).
        $this->handle();

        // Generate Inertia response (HTML or JSON)
        $response = InertiaAdapter::render($component, $props);

        // If Inertia SPA request: return JSON directly
        if ($response instanceof JsonResponse) {
            return $response;
        }

        // Otherwise, first visit → wrap in Moodle layout
        return $this->render($response);
    }

    /**
     * Generates an Inertia location response.
     *
     * Use for hard redirects to destinations outside the SPA (non-Inertia pages,
     * external URLs). Triggers a full browser load on the Inertia client.
     * For internal redirects after POST/PUT/DELETE, prefer `inertia_redirect()`.
     *
     * @param string $route  the name of the route to redirect or navigate to
     * @param array  $params an optional array of parameters to include with the route
     *
     * @return RedirectResponse|Response the generated Inertia location response
     */
    protected function inertiaLocation(string $route, array $params = []): RedirectResponse|Response
    {
        return InertiaAdapter::location($route, $params);
    }

    /**
     * Generates an Inertia-friendly redirect to another Inertia page (303 See Other).
     *
     * Use after POST/PUT/DELETE to redirect back to an Inertia page. The client
     * follows with GET and updates in place — no full browser reload.
     *
     * @param string $route  the name of the route to redirect to
     * @param array  $params an optional array of parameters to include with the route
     *
     * @return RedirectResponse 303 See Other pointing to the resolved route URL
     */
    protected function inertiaRedirect(string $route, array $params = []): RedirectResponse
    {
        return InertiaAdapter::redirect($route, $params);
    }

    /**
     * Render a renderable widget using a Moodle renderer component.
     *
     * @param renderable $widget    renderable instance to output
     * @param string     $component renderer component name (defaults to plugin component)
     *
     * @return Response
     *
     * @throws moodle_exception
     */
    protected function renderFromRenderer(renderable $widget, ?string $component = null): Response
    {
        return $this->render($widget, $component ?? $this->hostComponent()->componentName());
    }

    /**
     * Render content using Moodle mustache templates.
     *
     * @param string $templatename    The template view. e.g. 'local_example/dashboard'
     * @param array  $templatecontext The context for the template
     *
     * @return Response
     *
     * @throws moodle_exception
     */
    protected function renderFromTemplate(string $templatename, array $templatecontext = []): Response
    {
        return $this->render(OutputSupport::renderFromTemplate($templatename, $templatecontext));
    }

    /**
     * Display an error page with a specific message and status code.
     *
     * @param string $message Error message
     * @param int    $status  HTTP status code (default is 400)
     *
     * @return Response
     *
     * @throws moodle_exception
     */
    protected function errorPage(string $message, int $status = Response::HTTP_BAD_REQUEST): Response
    {
        $this->setPageTitle(LangSupport::getString('error', 'error'));
        $this->setPageHeading(LangSupport::getString('error', 'error'));

        $this->handle(); // Process login, permissions, and set the page context

        // Render Moodle's standard error page.
        $content = OutputSupport::header();
        $content .= OutputSupport::notification($message, 'notifyproblem');

        if ($this->request && $debug_output = $this->requestInput($this->request, 'debug_output')) {
            $content .= '<pre>' . s($debug_output) . '</pre>';
        }

        $content .= OutputSupport::footer();

        return new Response($content, $status);
    }

    /**
     * Generates a URL from the given parameters.
     *
     * @param string $route         route name registered in the router
     * @param array  $parameters    parameters to inject into the route placeholders
     * @param int    $referenceType URL reference type (absolute path or absolute URL)
     *
     * @return moodle_url
     *
     * @see UrlGeneratorInterface
     */
    protected function urlGenerator(string $route, array $parameters = [], int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH): moodle_url
    {
        // Router::generateUrl returns a string (RouterInterface contract). Wrap it
        // into a moodle_url for the controller helper's declared return type.
        return new moodle_url(Kernel::routing()->generateUrl($route, $parameters, $referenceType));
    }

    /**
     * Helper to perform a redirect.
     *
     * @param moodle_url|string $url
     * @param int               $status
     *
     * @return RedirectResponse
     */
    protected function redirect(moodle_url|string $url, int $status = Response::HTTP_FOUND): RedirectResponse
    {
        if ($url instanceof moodle_url) {
            $url = $url->out(false);
        }

        return new RedirectResponse($url, $status);
    }

    /**
     * Redirect to a named route with fallback support.
     *
     * @param string $route
     * @param array  $parameters
     * @param int    $status
     *
     * @return RedirectResponse
     */
    protected function redirectToRoute(string $route, array $parameters = [], int $status = Response::HTTP_FOUND): RedirectResponse
    {
        $try_routes = [$route, 'error', 'home'];

        foreach ($try_routes as $candidate) {
            try {
                // If route exists, this succeeds
                $url = $this->urlGenerator($candidate, $candidate === $route ? $parameters : []);

                return $this->redirect($url, $status);
            } catch (Exception) {
                // Intentionally suppressed: route may not exist; loop tries next fallback candidate.
            }
        }

        // Ultimate fallback if even 'error' route is missing — the owning
        // plugin's entry point (e.g. /local/middag/index.php).
        return $this->redirect('/' . MoodleHostContext::slashed($this->hostComponent()->componentName()) . '/index.php', $status);
    }

    // =========================================================================
    // Service resolution
    // =========================================================================

    /**
     * Retrieve a service from the container safely.
     *
     * @template T
     *
     * @param class-string<T>|string $serviceName
     *
     * @return null|T the service instance or null if not found
     */
    protected function getService(string $serviceName): mixed
    {
        try {
            $container = $this->container();

            if ($container->has($serviceName)) {
                return $container->get($serviceName);
            }
        } catch (ContainerExceptionInterface $containerException) {
            if (class_exists(Debug::class)) {
                Debug::traceException($containerException);
            }
        }

        return null;
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    /**
     * The component context of the product that owns the controller.
     */
    private function hostComponent(): HostComponentContextInterface
    {
        return $this->hostComponent ?? throw new LogicException(sprintf(
            "%s has no host component: it is resolved as a service of its product's container, which autowires setHostComponent().",
            static::class,
        ));
    }

    /**
     * Read a request value from the route attributes, then the query string,
     * then the body: the lookup order of Request::get(), which Symfony 8
     * removed.
     */
    private function requestInput(Request $request, string $key): mixed
    {
        if ($request->attributes->has($key)) {
            return $request->attributes->get($key);
        }

        return $request->query->all()[$key] ?? $request->request->all()[$key] ?? null;
    }

    /**
     * Restore the per-request state to its baseline, forget which request
     * preHandle() passed for, then let the subclass clear its own state.
     */
    private function restoreRequestState(): void
    {
        $this->preHandledRequest = null;
        $this->captureRequestBaseline();

        foreach ($this->requestBaseline ?? [] as $property => $value) {
            $this->{$property} = $value;
        }

        $this->resetRequestState();
    }

    /**
     * Take the baseline the first time it is needed: the property defaults
     * and whatever the constructor (or a setter called before the controller
     * first served a request) set.
     */
    private function captureRequestBaseline(): void
    {
        if ($this->requestBaseline !== null) {
            return;
        }

        $this->requestBaseline = [];

        foreach (self::REQUEST_STATE as $property) {
            $this->requestBaseline[$property] = $this->{$property};
        }
    }

    /**
     * Initialize request properties.
     */
    private function initializeRequest(): void
    {
        $this->captureRequestBaseline();

        if (!$this->request instanceof Request) {
            throw new LogicException(sprintf('%s received no request: the kernel hands it through setRequest() before the action runs.', static::class));
        }

        $this->params = $this->request->query->all();
        // Modern Symfony approach for payload (JSON/POST)
        $this->payload = $this->request->getPayload()->all();
    }
}
