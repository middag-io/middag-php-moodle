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

/** A facade of a fixture product over its greeter. */
final class ProductAGreeterFacade extends ProductAFacade
{
    public static function getFacadeAccessor(): string
    {
        return FixtureGreeter::class;
    }
}
