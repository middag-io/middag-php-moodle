<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Bus;

use LogicException;
use Middag\Framework\Bus\Console\RunRecurringCommand;
use Middag\Framework\Bus\DependencyInjection\RecurringCommandPass;
use Middag\Moodle\Runtime\Kernel;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs one `#[RecurringCommand]` of a plugin now, by hand.
 *
 * A plugin's `cli/run_recurring.php` defines `CLI_SCRIPT` and calls
 * `RecurringCommandCli::run(\local_example\Kernel::class, $argv)`:
 *
 *     php cli/run_recurring.php CleanOrders --by="Ana, ticket 12"
 *
 * The library ships no script. The command is named by its class, or by its
 * short name when only one has it, also when it has no scheduled task. It takes
 * the turn that cron takes ({@see MoodleRecurringTurn}), runs with no current
 * user, as cron runs it, and the log says who asked: `--by`, else the system
 * account of the script ({@see RunRecurringCommand}).
 *
 * @api
 */
final class RecurringCommandCli
{
    /**
     * @param class-string<Kernel> $kernelClass the plugin's kernel class
     * @param list<string>         $argv        the script arguments, the script name first
     * @param null|OutputInterface $output      where the command writes; the console of the script by default
     *
     * @return int 0 when it ran, 1 when it failed, 2 when the call is wrong, 3 when nothing was done, because a run did not end or because it asked and nobody could answer
     *
     * @throws LogicException outside a CLI script
     */
    public static function run(string $kernelClass, array $argv, ?OutputInterface $output = null): int
    {
        return OneCommandCli::run('RecurringCommandCli::run()', $kernelClass, RecurringCommandPass::RUN_COMMAND_ID, $argv, $output);
    }
}
