<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security\Fixture;

use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Attribute\Csrf;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Moodle\Http\Controller\AbstractController;
use RuntimeException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;

/**
 * Page routes with each access declaration.
 *
 * @internal
 */
final class AccessPageController extends AbstractController
{
    public function undeclared(): Response
    {
        return $this->ran('undeclared');
    }

    #[Auth]
    public function secured(): Response
    {
        return $this->ran('secured');
    }

    #[Auth(capabilities: ['orders.manage'])]
    public function manage(): Response
    {
        return $this->ran('manage');
    }

    #[Auth(login: false)]
    public function open(): Response
    {
        return $this->ran('open');
    }

    /** A public page that shows more to who is logged in. */
    #[Auth(login: false)]
    public function openAsksWho(AuthenticatorInterface $authenticator): Response
    {
        $response = $this->ran('openAsksWho');

        return new Response($response->getContent() . ($authenticator->check() ? ' in' : ' out'));
    }

    #[Auth(login: false)]
    #[Csrf(disabled: true)]
    public function openOptOut(): Response
    {
        return $this->ran('openOptOut');
    }

    #[Auth(login: false)]
    #[Csrf(disabled: true)]
    public function neutral(): Response
    {
        return $this->ran('neutral')->setPublic()->setSharedMaxAge(600);
    }

    /** A mutation that answers with a redirect, as an Inertia form does. */
    #[Auth]
    public function mutate(): RedirectResponse
    {
        AccessLog::$events[] = 'action';
        AccessLog::$events[] = 'mutated';

        return new RedirectResponse('/done', Response::HTTP_SEE_OTHER);
    }

    #[Auth]
    public function cached(): Response
    {
        return $this->ran('cached')->setPublic()->setSharedMaxAge(600);
    }

    #[Auth]
    public function optOutHeader(): Response
    {
        $response = $this->ran('optOutHeader');
        $response->setPublic();
        $response->setSharedMaxAge(600);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }

    #[Auth]
    public function broken(): Response
    {
        AccessLog::$events[] = 'action';

        throw new RuntimeException('the action failed');
    }

    private function ran(string $action): Response
    {
        AccessLog::$events[] = 'action';

        return new Response($action);
    }
}
