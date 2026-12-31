<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Bus;

use LogicException;
use Middag\Framework\Bus\DependencyInjection\MessengerConsoleCommands;
use Middag\Framework\Runtime\Internal\StandaloneConsole;
use Middag\Moodle\Runtime\Kernel;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

/**
 * Runs `messenger:failed:show`, `messenger:failed:retry` and `messenger:failed:remove` over a plugin's container.
 *
 * A plugin's `cli/failed_messages.php` defines `CLI_SCRIPT` and calls
 * `FailedMessagesCli::run(\local_example\Kernel::class, $argv)`. The library
 * ships no script. The three commands are services tagged `middag.host_entry`
 * (Symfony's own classes, wired by `MoodleBootstrap`), and nothing else is read
 * from the container. The Worker the retry command runs goes through the
 * bus middleware that sets up the message's Moodle user.
 *
 * @api
 */
final class FailedMessagesCli
{
    private const array COMMANDS = [
        MessengerConsoleCommands::FAILED_SHOW,
        MessengerConsoleCommands::FAILED_RETRY,
        MessengerConsoleCommands::FAILED_REMOVE,
    ];

    /**
     * @param class-string<Kernel> $kernelClass the plugin's kernel class
     * @param list<string>         $argv        the script arguments, the script name first
     * @param null|OutputInterface $output      where the command writes; the console of the script by default
     *
     * @return int the exit code of the command; 2 when the call is wrong, 3 when a removal or a repeat needed an answer and nobody could give it, or when another run of the recurring command did not end
     *
     * @throws LogicException outside a CLI script: a web request must not switch the Moodle user
     */
    public static function run(string $kernelClass, array $argv, ?OutputInterface $output = null): int
    {
        CliGuard::require('FailedMessagesCli::run()');

        // With nobody at the terminal, a yes or no question receives no, and the code is 3.
        $application = $kernelClass::get(StandaloneConsole::class);
        $application->setAutoExit(false);

        foreach (self::COMMANDS as $id) {
            $command = $kernelClass::get($id);

            if (!$command instanceof Command) {
                throw new LogicException(sprintf('The service "%s" is not a console command.', $id));
            }

            $application->addCommand($command);
        }

        $output ??= new ConsoleOutput();
        $input = new ArgvInput($argv);

        if (($argv[1] ?? '') === 'messenger:failed:retry' && $input->hasParameterOption('--force', true) && \defined('STDIN')) {
            // With no id, Symfony refuses a retry where nobody can answer. A stream of
            // answers, also an empty one, lets a script repeat all with `--force`. Without
            // that option an empty one would be taken as "retry".
            $input->setStream(\STDIN);
        }

        $status = $application->run($input, $output);

        if (($argv[1] ?? '') === 'messenger:failed:show') {
            self::sayWhereTheUnreadableAre($kernelClass, $output);
        }

        return $status;
    }

    /** @param class-string<Kernel> $kernelClass */
    private static function sayWhereTheUnreadableAre(string $kernelClass, OutputInterface $output): void
    {
        try {
            $rows = $kernelClass::get(UnreadableRows::class);
        } catch (ServiceNotFoundException) {
            return;
        }

        $output->writeln($rows->note());
    }
}
