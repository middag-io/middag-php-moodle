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
use Middag\Framework\Form\Contract\FormValidatorInterface;
use Middag\Framework\Form\Renderer\RendererRegistry;
use Middag\Framework\Http\Controller\AbstractController as FrameworkAbstractController;
use Middag\Framework\Http\Inertia\InertiaFactory;
use Middag\Framework\Http\Inertia\InertiaResponse;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Moodle\Http\Contract\MoodleControllerInterface;
use Middag\Moodle\Http\RequestOrigin;
use Middag\Moodle\Output\Widget;
use Middag\Moodle\Support\ContextSupport;
use Middag\Moodle\Support\LangSupport;
use Middag\Moodle\Support\OutputSupport;
use Middag\Moodle\Support\PageSupport;
use Middag\Moodle\Support\UrlSupport;
use Middag\Ui\Form\Contract\FormInterface;
use Middag\Ui\Shared\Enum\RenderTarget;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionUnionType;
use stdClass;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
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
 * the framework's access gate from `#[Auth]` and `#[Csrf]`
 * before the controller runs. {@see self::preHandle()} carries only the
 * course and enrolment check of `require_login($course, $cm)`.
 *
 * @api
 *
 * @see MoodleControllerInterface
 */
abstract class AbstractController extends FrameworkAbstractController implements MoodleControllerInterface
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

    // --- Enrolment check ---

    /** The course of the enrolment check of {@see self::preHandle()}; null runs none. */
    protected mixed $course = null;

    /** The course module of the enrolment check, with {@see self::$course}. */
    protected mixed $cm = null;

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

    /** The component of the plugin that owns the controller, set by autowiring. */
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
    // Request
    // =========================================================================

    /**
     * The framework's subscribed services, the form renderer registry that
     * {@see self::renderForm()} reads and the form validator that
     * {@see self::setForm()} gives a framework form it builds.
     *
     * @return array<string, string>
     */
    public static function getSubscribedServices(): array
    {
        return [
            ...parent::getSubscribedServices(),
            RendererRegistry::class => '?' . RendererRegistry::class,
            FormValidatorInterface::class => '?' . FormValidatorInterface::class,
        ];
    }

    /**
     * Receive the component context of the plugin that owns the controller.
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

        parent::setRequest($request);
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
            throw new LogicException(sprintf('%s received no request: the kernel hands it through setRequest() before the action runs.', static::class));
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
     * An instance is kept as given. A class name is built by its kind:
     *
     * - a framework form (a {@see FormInterface}, such as a subclass of the
     *   framework's `AbstractForm`) gets the {@see FormValidatorInterface} the
     *   container binds when its constructor takes one first (required, or
     *   optional when the container binds one); its constructor may require
     *   nothing else, and `$formparams` is not passed to it. A form that needs more is declared
     *   as an argument of the action, which the framework resolves from the
     *   container, or passed here as an instance;
     * - a Moodle `moodleform` is built as Moodle builds it, with `$formparams`
     *   as its custom data.
     *
     * Any other class name fails with a `coding_exception` that says how to
     * build it. A framework form is rendered by {@see self::renderForm()}, not by
     * {@see self::render()}, and the `moodleform` submission helpers refuse it.
     *
     * @param object|string $form       Class string or instance
     * @param mixed         $formparams Custom data of a `moodleform` built from its class name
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

        $this->form = is_object($form) ? $form : $this->buildForm($form, $formparams);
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
    public function setUrlFromRoute(string $route, array $parameters = [], int $referenceType = UrlGeneratorInterface::ABSOLUTE_URL): void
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
     * Check if the bound form was submitted and validated.
     */
    protected function handleFormSubmission(): bool
    {
        $this->refuseFrameworkForm(__FUNCTION__);

        return is_object($this->form) && $this->form->is_submitted() && $this->form->is_validated();
    }

    /**
     * Return submitted form data when valid, otherwise false.
     */
    protected function processFormSubmission(): mixed
    {
        $this->refuseFrameworkForm(__FUNCTION__);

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
        $this->refuseFrameworkForm(__FUNCTION__);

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
        $this->refuseFrameworkForm(__FUNCTION__);

        return is_object($this->form) && $this->form->is_submitted();
    }

    /**
     * Internal helper to render the form and return HTML.
     *
     * Only a `moodleform` is rendered here, which {@see self::render()} appends
     * to the page. A framework form ({@see FormInterface}) renders nothing: it
     * is rendered through {@see self::renderForm()}, which picks the HTML or
     * the Inertia renderer and would otherwise render it twice.
     */
    protected function renderFormHtml(): string
    {
        if (empty($this->form) || $this->form instanceof FormInterface) {
            return '';
        }

        ob_start();
        if (is_object($this->form)) {
            $this->form->display();
        }

        // ob_get_clean() answers false only without an active buffer, which
        // ob_start() above rules out.
        return ob_get_clean() ?: '';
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
     * @throws moodle_exception
     */
    protected function renderForm(FormInterface $form, ?RenderTarget $target = null): InertiaResponse|Response
    {
        $target ??= $this->defaultRenderTarget();

        $container = $this->container();
        $registry = $container->has(RendererRegistry::class) ? $container->get(RendererRegistry::class) : null;

        if (!$registry instanceof RendererRegistry) {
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
                // An id, a record of Moodle or an entity.
                $course = match (true) {
                    $this->course instanceof stdClass => $this->course->id,
                    is_object($this->course) && is_callable([$this->course, 'get_id']) => call_user_func([$this->course, 'get_id']),
                    default => $this->course,
                };
                $this->setContext(ContextSupport::course((int) $course));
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
            return new moodle_url($this->pageUrl);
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
     * Render a Moodle view (HTML response) or widget.
     *
     * It appends only a `moodleform` set by {@see self::setForm()}; a framework
     * form is rendered by {@see self::renderForm()}.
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
     * The Inertia page of `$component` with `$props`, returned unconverted.
     *
     * The framework's `InertiaRequestListener` turns it into the HTTP response
     * on `kernel.view`, only for the main request its kernel recorded: JSON for
     * an Inertia visit, and for a first visit the HTML of the plugin's
     * `htmlBootstrap`, inside Moodle's page layout.
     *
     * @param string               $component the name of the Inertia component to render
     * @param array<string, mixed> $props     the props passed to the component
     *
     * @throws moodle_exception
     */
    protected function inertia(string $component, array $props = []): InertiaResponse
    {
        // Guarantees auth and page setup on all paths (initial visit and SPA).
        $this->handle();

        return InertiaFactory::render($component, $props, $this->request);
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
        $this->setPageTitle((string) LangSupport::getString('error', 'error'));
        $this->setPageHeading((string) LangSupport::getString('error', 'error'));

        $this->handle(); // Process login, permissions, and set the page context

        // Render Moodle's standard error page.
        // Returned, not printed: the response holds the whole page.
        $content = OutputSupport::header(true);
        $content .= OutputSupport::notification($message, 'notifyproblem');

        if ($this->request && $debug_output = $this->requestInput($this->request, 'debug_output')) {
            $content .= '<pre>' . s($debug_output) . '</pre>';
        }

        $content .= OutputSupport::footer(true);

        return new Response($content, $status);
    }

    /**
     * Generates a URL from the given parameters, as a Moodle URL.
     *
     * The URL comes from the router the container binds as
     * `UrlGeneratorInterface`, the same one {@see self::generateUrl()} and
     * {@see self::redirectToRoute()} read.
     *
     * @param string $route         route name registered in the router
     * @param array  $parameters    parameters to inject into the route placeholders
     * @param int    $referenceType URL reference type (absolute URL by default: a Moodle URL is a full URL)
     *
     * @return moodle_url
     *
     * @throws RouteNotFoundException when no route has that name
     *
     * @see UrlGeneratorInterface
     */
    protected function urlGenerator(string $route, array $parameters = [], int $referenceType = UrlGeneratorInterface::ABSOLUTE_URL): moodle_url
    {
        return new moodle_url(RequestOrigin::withoutSitePath($this->generateUrl($route, $parameters, $referenceType)));
    }

    /**
     * Helper to perform a redirect; it also takes a Moodle URL.
     *
     * @param moodle_url|string $url
     * @param int               $status
     *
     * @return RedirectResponse
     */
    protected function redirect(moodle_url|string $url, int $status = Response::HTTP_FOUND): RedirectResponse
    {
        return parent::redirect($url instanceof moodle_url ? $url->out(false) : $url, $status);
    }

    /**
     * Take the baseline the first time a request is bound, then read the
     * query and the payload.
     */
    protected function initializeRequest(): void
    {
        $this->captureRequestBaseline();

        parent::initializeRequest();
    }

    /**
     * The submission helpers speak the `moodleform` API; a framework form
     * held by {@see self::setForm()} is refused with how to read it instead.
     *
     * @throws coding_exception
     */
    private function refuseFrameworkForm(string $method): void
    {
        if ($this->form instanceof FormInterface) {
            throw new coding_exception(sprintf(
                "%s() reads a Moodle moodleform, and the form set is the framework form '%s'. Hydrate and validate it with hydrate() and validate(), then read isSubmittedAndValid() and validated(), or declare it as an argument of the action, which the framework resolves hydrated and validated; render it with renderForm().",
                $method,
                $this->form::class,
            ));
        }
    }

    /**
     * Build a form named by its class: a framework form with its validator, a
     * `moodleform` with its custom data.
     *
     * @throws coding_exception
     */
    private function buildForm(string $form, mixed $formparams): object
    {
        if (is_a($form, FormInterface::class, true)) {
            return $this->buildFrameworkForm($form);
        }

        if (is_a($form, 'moodleform', true)) {
            return new $form(null, $formparams);
        }

        throw new coding_exception(sprintf(
            "The form class '%s' is neither a framework form (%s) nor a Moodle moodleform. Extend one of the two, or pass a built instance to setForm().",
            $form,
            FormInterface::class,
        ));
    }

    /**
     * Build a framework form with the validator the container binds.
     *
     * @param class-string<FormInterface> $form
     *
     * @throws coding_exception
     */
    private function buildFrameworkForm(string $form): FormInterface
    {
        $class = new ReflectionClass($form);

        if (!$class->isInstantiable()) {
            throw new coding_exception(sprintf("The form class '%s' cannot be instantiated.", $form));
        }

        $constructor = $class->getConstructor();
        $parameters = $constructor?->getParameters() ?? [];
        $required = $constructor?->getNumberOfRequiredParameters() ?? 0;
        $takesValidator = $parameters !== [] && $this->acceptsValidator($parameters[0]);

        if ($required > 1 || ($required === 1 && !$takesValidator)) {
            throw new coding_exception(sprintf(
                "The form class '%s' needs more than the form validator to be built: its constructor must take a %s first and require nothing else. Declare it as an argument of the action, which the framework resolves from the container, or pass a built instance to setForm().",
                $form,
                FormValidatorInterface::class,
            ));
        }

        if (!$takesValidator) {
            return $class->newInstance();
        }

        $container = $this->container();
        $validator = $container->has(FormValidatorInterface::class) ? $container->get(FormValidatorInterface::class) : null;

        if ($validator instanceof FormValidatorInterface) {
            return $class->newInstance($validator);
        }

        if ($required === 0) {
            return $class->newInstance();
        }

        throw new coding_exception(sprintf(
            "The form class '%s' needs the %s the container binds, and the controller's container has none.",
            $form,
            FormValidatorInterface::class,
        ));
    }

    /**
     * Whether a constructor parameter takes the form validator: a type that
     * {@see FormValidatorInterface} satisfies, alone or in a union. An untyped
     * parameter does not count, so it is never given a validator by guess.
     */
    private function acceptsValidator(ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();
        $types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];

        foreach ($types as $member) {
            if ($member instanceof ReflectionNamedType && !$member->isBuiltin() && is_a(FormValidatorInterface::class, $member->getName(), true)) {
                return true;
            }
        }

        return false;
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    /**
     * The component context of the plugin that owns the controller.
     */
    private function hostComponent(): HostComponentContextInterface
    {
        return $this->hostComponent ?? throw new LogicException(sprintf(
            "%s has no host component: it is resolved as a service of its plugin's container, which autowires setHostComponent().",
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
}
