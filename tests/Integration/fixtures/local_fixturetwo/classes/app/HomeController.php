<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace local_fixturetwo\app;

use Middag\Framework\Http\Attribute\Auth;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Tests\Integration\Fixture\FixtureComposition;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The fixture's page: a plain response that names the product.
 */
#[Auth(login: true, capabilities: [FixtureComposition::VIEW_KEY])]
#[Route(name: 'fixturetwo_')]
final class HomeController extends AbstractController
{
    public const string ROUTE_INDEX = 'fixturetwo_index';

    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return new Response(Kernel::COMPONENT);
    }
}
