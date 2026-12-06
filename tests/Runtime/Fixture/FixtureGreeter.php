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

/** A service of a fixture product. */
class FixtureGreeter
{
    public function __construct(
        public string $greeting = 'hello',
    ) {}

    public function greet(): string
    {
        return $this->greeting;
    }
}
