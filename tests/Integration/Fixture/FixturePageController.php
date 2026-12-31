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
use core\notification;
use LogicException;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Inertia\InertiaAdapter;
use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Framework\Http\Session\FlashedErrors;
use Middag\Framework\Logging\DebugSwitch;
use Middag\Moodle\Form\MformFieldMapper;
use Middag\Moodle\Form\MformRenderer;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Runtime\Kernel;
use Middag\Ui\Form\Contract\FieldInterface;
use Middag\Ui\Form\Contract\FormInterface;
use Middag\Ui\Form\FieldConstraints;
use Middag\Ui\Form\FieldDefinition;
use Middag\Ui\Form\FieldMessage;
use Middag\Ui\Form\FormErrors;
use Middag\Ui\Form\FormState;
use Middag\Ui\Shared\Enum\FieldType;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * The pages of a fixture plugin. Each fixture plugin extends it with its
 * route name prefix, so both plugins serve the same paths from their own
 * kernels.
 *
 * - `/` needs the plugin's view capability (a refusal is a 403, no login a
 *   redirect to the login page);
 * - `/session/write` leaves a flash, a flashed validation error and an
 *   intended URL in the plugin's session bags;
 * - `/session/read` reports what the plugin's bags hold, and the sesskey;
 * - `/notifications/add` and `/notifications/fetch` queue and drain Moodle's
 *   notification queue;
 * - POST `/counter` changes state (a counter in the plugin config), so a
 *   refused request is seen to have no side effect;
 * - `/body/limit` says how large a form may be;
 * - `/api/hello` is the route the native router bridge reaches on Moodle 5.1+;
 * - `/inertia/urls` generates each plugin's index route through the Inertia
 *   URL generator the serving plugin wrote;
 * - `/form` renders a one-field form through the library's mform renderer,
 *   with a value and a field error, on Moodle's own formslib;
 * - `/form/choice` shows a record whose choices are no longer offered, and
 *   answers what the form accepts when it is sent back;
 * - `/form/file` shows a form with a file, and answers the same;
 * - `/form/condition` shows a form whose fields come and go, twice, and answers
 *   what it accepts;
 * - `/log/debug` says of which parts the detailed log is on;
 * - `/other/nested` handles the other plugin's `/inertia/urls` inside this
 *   request, and `/other/callback` asks the other plugin's gate for its
 *   index page, as a callback of that plugin would on this page.
 */
abstract class FixturePageController extends AbstractController
{
    public const string INTENDED_KEY = 'fixture.intended';

    public const string COUNTER_KEY = 'counter';

    #[Auth(login: true, capabilities: [FixtureComposition::VIEW_KEY])]
    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return new Response(static::component());
    }

    #[Auth(login: true)]
    #[Route('/session/write', name: 'session_write', methods: ['GET'])]
    public function writeSession(Request $request): JsonResponse
    {
        $session = $request->getSession();

        if (!$session instanceof FlashBagAwareSessionInterface) {
            throw new LogicException('The fixture session has no flash bag.');
        }

        $session->getFlashBag()->add('success', 'from ' . static::component());
        (new FlashedErrors($session))->flash(new FormErrors(['title' => 'Title is required.']));
        $session->set(self::INTENDED_KEY, '/local/' . substr(static::component(), 6) . '/index.php');

        return new JsonResponse(['sesskey' => sesskey()]);
    }

    #[Auth(login: true)]
    #[Route('/session/read', name: 'session_read', methods: ['GET'])]
    public function readSession(Request $request): JsonResponse
    {
        $session = $request->getSession();

        if (!$session instanceof FlashBagAwareSessionInterface) {
            throw new LogicException('The fixture session has no flash bag.');
        }

        return new JsonResponse([
            'component' => static::component(),
            'flashes' => $session->getFlashBag()->peekAll(),
            // The validation errors the previous request flashed, as the
            // framework shared them for this request.
            'errors' => json_decode((string) json_encode(InertiaManager::getShared()['errors'] ?? null), true),
            'intended' => $session->get(self::INTENDED_KEY),
            'sesskey' => sesskey(),
        ]);
    }

    #[Auth(login: true)]
    #[Route('/api/hello', name: 'api_hello', methods: ['GET'])]
    public function hello(): Response
    {
        return new Response(static::component() . ':hello');
    }

    #[Auth(login: true)]
    #[Route('/inertia/urls', name: 'inertia_urls', methods: ['GET'])]
    public function inertiaUrls(): JsonResponse
    {
        $urls = [];

        foreach (['fixtureone_index', 'fixturetwo_index'] as $route) {
            try {
                $urls[$route] = InertiaAdapter::redirect($route)->getTargetUrl();
            } catch (RouteNotFoundException) {
                $urls[$route] = null;
            }
        }

        return new JsonResponse(['component' => static::component(), 'urls' => $urls]);
    }

    #[Auth(login: true)]
    #[Route('/form', name: 'form', methods: ['GET'])]
    public function form(): Response
    {
        global $PAGE;

        $PAGE->set_context(context_system::instance());
        $PAGE->set_url('/local/' . substr(static::component(), 6) . '/index.php/form');

        $title = new FieldDefinition('title', FieldType::Text, 'Title', null, null, new FieldConstraints(required: true), [], [], []);
        $state = new FormState(['title' => 'Draft'], ['title' => new FieldMessage('Title is too short.', 'validation.min', 'validators')]);

        $form = new readonly class($title, $state) implements FormInterface {
            public function __construct(private FieldDefinition $title, private FormState $state) {}

            public function schema(): array
            {
                return [new readonly class($this->title) implements FieldInterface {
                    public function __construct(private FieldDefinition $definition) {}

                    public function toDefinition(): FieldDefinition
                    {
                        return $this->definition;
                    }

                    public function name(): string
                    {
                        return $this->definition->name;
                    }
                }];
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
                return $this->state;
            }
        };

        return new Response((new MformRenderer(new MformFieldMapper()))->render($form)->body);
    }

    #[Auth(login: true)]
    #[Route('/log/debug', name: 'log_debug', methods: ['GET'])]
    public function detailedLog(DebugSwitch $debug): JsonResponse
    {
        return new JsonResponse(['orders' => $debug->isOn('orders'), 'invoices' => $debug->isOn('invoices')]);
    }

    #[Auth(login: true)]
    #[Route('/form/choice', name: 'form_choice', methods: ['GET'])]
    public function choiceForm(FixtureChoiceForm $form): Response
    {
        return $this->showChoiceForm($form);
    }

    #[Auth(login: true)]
    #[Route('/form/choice', name: 'form_choice_save', methods: ['POST'])]
    public function saveChoiceForm(FixtureChoiceForm $form): Response
    {
        return $form->isSubmittedAndValid() ? new JsonResponse($form->validated()) : $this->showChoiceForm($form);
    }

    #[Auth(login: true)]
    #[Route('/form/file', name: 'form_file', methods: ['GET'])]
    public function fileForm(FixtureFileForm $form): Response
    {
        global $PAGE;

        $PAGE->set_context(context_system::instance());
        $PAGE->set_url('/local/' . substr(static::component(), 6) . '/index.php/form/file');

        return new Response((new MformRenderer(new MformFieldMapper()))->render($form)->body);
    }

    #[Auth(login: true)]
    #[Route('/form/file', name: 'form_file_save', methods: ['POST'])]
    public function saveFileForm(FixtureFileForm $form): JsonResponse
    {
        return new JsonResponse(['errors' => array_keys($form->errors()), 'values' => $form->validated()]);
    }

    /** Shows a form with every type of field, with the values of a record when the address has them. */
    #[Auth(login: true)]
    #[Route('/form/every', name: 'form_every', methods: ['GET'])]
    public function everyFieldForm(Request $request, FixtureEveryFieldForm $form): Response
    {
        $form->hydrate($request->query->all('held'));

        return $this->showEveryFieldForm($form);
    }

    #[Auth(login: true)]
    #[Route('/form/every', name: 'form_every_save', methods: ['POST'])]
    public function saveEveryFieldForm(FixtureEveryFieldForm $form): Response
    {
        return $form->isSubmittedAndValid() ? new JsonResponse($form->validated()) : $this->showEveryFieldForm($form);
    }

    /** The same form twice, as a page with two of them has. */
    #[Auth(login: true)]
    #[Route('/form/condition', name: 'form_condition', methods: ['GET'])]
    public function conditionForm(FixtureConditionForm $form): Response
    {
        global $OUTPUT, $PAGE;

        $PAGE->set_context(context_system::instance());
        $PAGE->set_url('/local/' . substr(static::component(), 6) . '/index.php/form/condition');
        $renderer = new MformRenderer(new MformFieldMapper());

        return new Response($OUTPUT->header() . $renderer->render($form)->body . $renderer->render($form)->body . $OUTPUT->footer());
    }

    #[Auth(login: true)]
    #[Route('/form/condition', name: 'form_condition_save', methods: ['POST'])]
    public function saveConditionForm(FixtureConditionForm $form): JsonResponse
    {
        return new JsonResponse(['errors' => array_keys($form->errors()), 'values' => $form->validated()]);
    }

    #[Auth(login: true)]
    #[Route('/other/nested', name: 'other_nested', methods: ['GET'])]
    public function nested(): Response
    {
        return $this->otherKernel()::handleRequest(Request::create('/inertia/urls'));
    }

    #[Auth(login: true)]
    #[Route('/other/callback', name: 'other_callback', methods: ['GET'])]
    public function callback(): JsonResponse
    {
        $kernel = $this->otherKernel();
        $controller = substr($kernel, 0, -strlen('Kernel')) . 'HomeController';

        return new JsonResponse([
            'component' => $kernel::component()->componentName(),
            'outcome' => $kernel::decideForAction($controller, 'index')->name,
        ]);
    }

    #[Auth(login: true)]
    #[Route('/notifications/add', name: 'notifications_add', methods: ['GET'])]
    public function addNotification(): Response
    {
        notification::success('site-wide from ' . static::component());

        return new Response('queued');
    }

    #[Auth(login: true)]
    #[Route('/notifications/fetch', name: 'notifications_fetch', methods: ['GET'])]
    public function fetchNotifications(): JsonResponse
    {
        return new JsonResponse(array_map(
            static fn (\core\output\notification $notification): string => (string) $notification->get_message(),
            notification::fetch(),
        ));
    }

    #[Auth(login: true)]
    #[Route('/counter', name: 'counter_increment', methods: ['POST'])]
    // The same action under /api/, where the native router bridge forwards.
    #[Route('/api/counter', name: 'api_counter_increment', methods: ['POST'])]
    public function incrementCounter(): Response
    {
        set_config(self::COUNTER_KEY, self::counter(static::component()) + 1, static::component());

        return new Response('incremented');
    }

    /** How large a form may be here, which the PHP of the command line does not know. */
    #[Auth(login: true)]
    #[Route('/body/limit', name: 'body_limit', methods: ['GET'])]
    public function bodyLimit(): JsonResponse
    {
        return new JsonResponse(['bytes' => ini_parse_quantity((string) ini_get('post_max_size'))]);
    }

    /**
     * The value of the state-changing route's counter, read from the table so
     * another process sees what a request wrote.
     */
    public static function counter(string $component): int
    {
        global $DB;

        return (int) $DB->get_field('config_plugins', 'value', ['plugin' => $component, 'name' => self::COUNTER_KEY]);
    }

    /**
     * The fixture's component.
     */
    abstract protected static function component(): string;

    private function showChoiceForm(FixtureChoiceForm $form): Response
    {
        global $PAGE;

        $PAGE->set_context(context_system::instance());
        $PAGE->set_url('/local/' . substr(static::component(), 6) . '/index.php/form/choice');

        $errors = $form->errors() === [] ? [] : ['X-Form-Errors' => implode(',', array_keys($form->errors()))];

        return new Response((new MformRenderer(new MformFieldMapper($form->sources)))->render($form)->body, 200, $errors);
    }

    private function showEveryFieldForm(FixtureEveryFieldForm $form): Response
    {
        global $OUTPUT, $PAGE;

        $PAGE->set_context(context_system::instance());
        $PAGE->set_url('/local/' . substr(static::component(), 6) . '/index.php/form/every');
        $errors = $form->errors() === [] ? [] : ['X-Form-Errors' => implode(',', array_keys($form->errors()))];

        return new Response($OUTPUT->header() . (new MformRenderer(new MformFieldMapper($form->sources)))->render($form)->body . $OUTPUT->footer(), 200, $errors);
    }

    /**
     * The kernel class of the other fixture plugin.
     *
     * @return class-string<Kernel>
     */
    private function otherKernel(): string
    {
        $other = static::component() === 'local_fixtureone' ? 'local_fixturetwo' : 'local_fixtureone';

        return $other . '\app\Kernel';
    }
}
