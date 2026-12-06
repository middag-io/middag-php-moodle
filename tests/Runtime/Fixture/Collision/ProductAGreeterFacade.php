<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture\Collision;

use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAFacade;

/** A second facade with the short name of Fixture\ProductAGreeterFacade, in another namespace. */
final class ProductAGreeterFacade extends ProductAFacade
{
    public static function getFacadeAccessor(): string
    {
        return FixtureGreeter::class;
    }
}
