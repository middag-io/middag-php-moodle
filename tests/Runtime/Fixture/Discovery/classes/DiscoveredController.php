<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture\Discovery\classes;

use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Attribute\Csrf;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** A controller of a plugin's `classes/` directory, found by the service discovery. */
#[Auth(login: false)]
#[Csrf(disabled: true)]
final class DiscoveredController
{
    #[Route('/discovered', name: 'discovered')]
    public function index(DiscoveredService $service): Response
    {
        return new Response($service::class);
    }
}
