<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Logging;

use LogicException;
use Middag\Framework\Logging\DebugSwitch;
use Middag\Moodle\Bus\CliGuard;
use Middag\Moodle\Runtime\Kernel;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Turns on the detailed log of one part of a plugin, for up to 60 minutes.
 *
 * A plugin's `cli/debug_log.php` defines `CLI_SCRIPT` and calls
 * `DebugLogCli::run(\local_example\Kernel::class, $argv)`:
 *
 *     php cli/debug_log.php orders --minutes=30
 *     php cli/debug_log.php orders --off
 *
 * The library ships no script. A part is the module of a channel of the
 * framework's `LoggerFactory` that has the plugin's {@see DebugSwitch}. The
 * default logger, `LoggerInterface`, follows the debugging level of the site.
 *
 * The state is in the plugin's `cache.app`. With a cache that the servers share,
 * the pages and the cron of all of them see it. The default one is a directory of
 * each server, and the script then runs as the system user of the pages.
 *
 * @api
 */
final class DebugLogCli
{
    private const string COMMAND = 'middag.command.log_debug';

    /**
     * @param class-string<Kernel> $kernelClass the plugin's kernel class
     * @param list<string>         $argv        the script arguments, the script name first
     * @param null|OutputInterface $output      where the command writes; the console of the script by default
     *
     * @return int 0 when it is done, 1 when the cache did not keep it, 2 when the call is wrong
     *
     * @throws LogicException outside a CLI script
     */
    public static function run(string $kernelClass, array $argv, ?OutputInterface $output = null): int
    {
        CliGuard::require('DebugLogCli::run()');

        $command = $kernelClass::get(self::COMMAND);

        if (!$command instanceof Command) {
            throw new LogicException(sprintf('The service "%s" is not a console command.', self::COMMAND));
        }

        $application = new Application('detailed log');
        $application->setAutoExit(false);
        $application->addCommand($command);
        $application->setDefaultCommand((string) $command->getName(), true);

        return $application->run(new ArgvInput($argv), $output ?? new ConsoleOutput());
    }
}
