<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace local_fixtureone\app;

use Middag\Framework\Kernel\Facade\HookFacade;

/**
 * Hook facade in the fixture's slot.
 */
final class ProductHookFacade extends HookFacade
{
    protected static function facadeSlot(): string
    {
        return ProductFacade::class;
    }
}
