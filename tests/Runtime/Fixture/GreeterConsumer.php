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

/** A service built with the fixture greeter. */
final readonly class GreeterConsumer
{
    public function __construct(
        public FixtureGreeter $greeter,
    ) {}
}
