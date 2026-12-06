<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace local_fixturetwo\task;

use local_fixturetwo\app\Kernel;
use Middag\Moodle\Bus\AbstractMessengerAdhocTask;

// Cron and callbacks may load this class before lib.php: register the
// library's autoloader first.
require_once __DIR__ . '/../../lib.php';

/**
 * Runs the fixture's queued messages under Moodle's cron.
 */
final class queue_task extends AbstractMessengerAdhocTask
{
    protected static function kernelClass(): string
    {
        return Kernel::class;
    }
}
