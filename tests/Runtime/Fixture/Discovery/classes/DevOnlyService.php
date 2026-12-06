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

use Symfony\Component\DependencyInjection\Attribute\When;

/** A service the discovery registers only in the `dev` environment. */
#[When('dev')]
final class DevOnlyService {}
