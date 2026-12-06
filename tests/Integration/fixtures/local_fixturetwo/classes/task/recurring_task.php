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
use Middag\Moodle\Bus\AbstractRecurringCommandTask;
use Middag\Moodle\Tests\Integration\Fixture\FixtureRecurringCommand;

// Cron and the task admin page may load this class before lib.php.
require_once __DIR__ . '/../../lib.php';

/**
 * The fixture's projected scheduled task: its schedule comes from the
 * command's #[RecurringCommand] through db/tasks.php.
 */
final class recurring_task extends AbstractRecurringCommandTask
{
    public static function commandClass(): string
    {
        return FixtureRecurringCommand::class;
    }

    public function get_name(): string
    {
        return 'Fixture recurring command';
    }

    protected static function kernelClass(): string
    {
        return Kernel::class;
    }
}
