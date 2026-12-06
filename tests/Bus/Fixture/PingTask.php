<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use Middag\Moodle\Bus\AbstractRecurringCommandTask;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;

/**
 * The scheduled task of {@see RecurringPing}.
 *
 * @internal
 */
final class PingTask extends AbstractRecurringCommandTask
{
    public function get_name(): string
    {
        return 'Ping';
    }

    public static function commandClass(): string
    {
        return RecurringPing::class;
    }

    protected static function kernelClass(): string
    {
        return ProductAKernel::class;
    }
}
