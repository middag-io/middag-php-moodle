<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

use Middag\Framework\Kernel\Facade\HookFacade;

final class CaseHook extends HookFacade
{
    protected static function facadeSlot(): string
    {
        return CaseFacade::class;
    }
}
