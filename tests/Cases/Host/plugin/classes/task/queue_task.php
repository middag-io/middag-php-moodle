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

use Middag\Moodle\Bus\AbstractMessengerAdhocTask;
use Middag\Moodle\Tests\Cases\Host\CaseKernel;

require_once __DIR__ . '/../../lib.php';

final class queue_task extends AbstractMessengerAdhocTask
{
    protected static function kernelClass(): string
    {
        return CaseKernel::current();
    }
}
