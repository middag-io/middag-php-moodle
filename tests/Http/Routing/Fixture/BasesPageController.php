<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Routing\Fixture;

use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Attribute\Csrf;
use Middag\Moodle\Http\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A page controller on the Moodle base. The Moodle page setup is not what
 * these tests prove.
 *
 * @internal
 */
#[Auth(login: false)]
#[Csrf(disabled: true)]
final class BasesPageController extends AbstractController
{
    public function handle(): void {}

    #[Route(path: '/bases/go', name: 'bases_go')]
    public function go(): RedirectResponse
    {
        return $this->redirectToRoute('bases_target', ['id' => 5]);
    }

    #[Route(path: '/bases/target/{id}', name: 'bases_target')]
    public function target(string $id): Response
    {
        return new Response('target ' . $id);
    }
}
