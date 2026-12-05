<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Example\PurityFixture;

use core\context;
use ExampleVendor\Unlisted\Client;

/**
 * CI fixture: imports a namespace that no allowed package declares. The
 * Moodle host import (core\context) is allowed; the other one is not.
 *
 * @internal
 */
final readonly class Leak
{
    public function __construct(
        public Client $client,
        public context $context,
    ) {}
}
