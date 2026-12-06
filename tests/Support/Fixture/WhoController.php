<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Support\Fixture;

use Symfony\Component\HttpFoundation\Response;

/**
 * A controller that names the product whose container built it.
 *
 * @internal
 */
final readonly class WhoController
{
    public function __construct(private string $name) {}

    public function who(): Response
    {
        return new Response($this->name);
    }
}
