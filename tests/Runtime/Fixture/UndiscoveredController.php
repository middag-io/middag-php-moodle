<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** A controller outside the discovered directories: it is not a service. */
final class UndiscoveredController
{
    #[Route('/undiscovered', name: 'undiscovered')]
    public function index(): Response
    {
        return new Response('never');
    }
}
