<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace local_cases\task;

use Middag\Moodle\Bus\AbstractRecurringCommandTask;
use Middag\Moodle\Tests\Cases\Host\CaseKernel;
use Middag\Moodle\Tests\Cases\Schedule\App\src\LocalEarly as Declared;

require_once __DIR__ . '/../../lib.php';

final class local_early extends AbstractRecurringCommandTask
{
    public function get_name(): string
    {
        return 'local_early';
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
