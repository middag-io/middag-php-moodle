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

use Middag\Moodle\Tests\Integration\Fixture\FixturePageController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The fixture's pages, under its own route name prefix.
 */
#[Route(name: 'fixturetwo_')]
final class HomeController extends FixturePageController
{
    public const string ROUTE_INDEX = 'fixturetwo_index';

    protected static function component(): string
    {
        return Kernel::COMPONENT;
    }
}
