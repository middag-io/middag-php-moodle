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

/**
 * The query string of a search request.
 *
 * @internal
 */
final readonly class PayloadQuery
{
    public function __construct(
        public string $term = '',
        public int $page = 1,
    ) {}
}
