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
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Routes that declare their methods, a requirement and a default, and the
 * action of a route registered by hand.
 *
 * @internal
 */
#[Auth(login: false)]
#[Csrf(disabled: true)]
final class SemanticsController
{
    #[Route(path: '/sem/items', name: 'sem_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return new JsonResponse(['action' => 'list']);
    }

    #[Route(path: '/sem/items', name: 'sem_create', methods: ['POST'])]
    public function create(): JsonResponse
    {
        return new JsonResponse(['action' => 'create']);
    }

    #[Route(path: '/sem/only-post', name: 'sem_only_post', methods: ['POST'])]
    public function onlyPost(): JsonResponse
    {
        return new JsonResponse(['action' => 'only-post']);
    }

    #[Route(path: '/sem/item/{id}/{tab}', name: 'sem_item', requirements: ['id' => '\d+'], defaults: ['tab' => 'info'])]
    public function item(Request $request, string $id, string $tab): JsonResponse
    {
        return new JsonResponse(['action' => 'item', 'id' => $id, 'tab' => $tab, 'method' => $request->getMethod()]);
    }

    public function registered(Request $request): JsonResponse
    {
        return new JsonResponse(['action' => 'registered', 'method' => $request->getMethod()]);
    }
}
