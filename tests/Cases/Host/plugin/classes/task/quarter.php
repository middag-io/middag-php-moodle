<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace local_cases\task;

use Middag\Moodle\Bus\AbstractRecurringCommandTask;
use Middag\Moodle\Tests\Cases\Host\CaseKernel;
use Middag\Moodle\Tests\Cases\Schedule\App\src\Quarter as Declared;

require_once __DIR__ . '/../../lib.php';

final class quarter extends AbstractRecurringCommandTask
{
    public function get_name(): string
    {
        return 'quarter';
    }

    public static function commandClass(): string
    {
        return Declared::class;
    }

    protected static function kernelClass(): string
    {
        return CaseKernel::current();
    }
}
