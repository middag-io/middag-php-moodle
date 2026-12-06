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

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Routes that use the arguments of Symfony's `#[Route]`: the loader must read
 * them as Symfony's attribute loader does.
 *
 * @internal
 */
#[Route(path: '/parity', name: 'parity_')]
final class ParityController
{
    #[Route(path: '/plain', name: 'plain')]
    public function plain(): Response
    {
        return new Response('plain');
    }

    #[Route(path: '/post', name: 'post', methods: ['POST'])]
    public function post(): Response
    {
        return new Response('post');
    }

    #[Route(path: '/items/{id}/{tab}', name: 'item', requirements: ['id' => '\d+'], defaults: ['tab' => 'info'], methods: ['GET', 'HEAD'])]
    public function item(): Response
    {
        return new Response('item');
    }

    #[Route(path: '/hosted', name: 'hosted', host: 'api.example.test', schemes: ['https'])]
    public function hosted(): Response
    {
        return new Response('hosted');
    }

    #[Route(path: '/low', name: 'low', priority: -5)]
    #[Route(path: '/high', name: 'high', priority: 10)]
    public function prioritised(): Response
    {
        return new Response('prioritised');
    }

    #[Route(path: ['en' => '/localized', 'pt' => '/localizado'], name: 'localized')]
    public function localized(): Response
    {
        return new Response('localized');
    }
}
