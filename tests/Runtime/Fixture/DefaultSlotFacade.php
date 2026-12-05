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

use Middag\Framework\Kernel\Facade\AbstractFacade;

/** A facade base that stays on the framework's default slot. */
abstract class DefaultSlotFacade extends AbstractFacade {}
