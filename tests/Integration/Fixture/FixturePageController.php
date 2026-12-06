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

use core\notification;
use LogicException;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Framework\Http\Session\FlashedErrors;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Ui\Form\FormErrors;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The pages of a fixture product. Each fixture plugin extends it with its
 * route name prefix, so both products serve the same paths from their own
 * kernels.
 *
 * - `/` needs the product's view capability (a refusal is a 403, no login a
 *   redirect to the login page);
 * - `/session/write` leaves a flash, a flashed validation error and an
 *   intended URL in the product's session bags;
 * - `/session/read` reports what the product's bags hold, and the sesskey;
 * - `/notifications/add` and `/notifications/fetch` queue and drain Moodle's
 *   notification queue;
 * - POST `/counter` changes state (a counter in the plugin config), so a
 *   refused request is seen to have no side effect;
 * - `/api/hello` is the route the native router bridge reaches on Moodle 5.1+.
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
}
