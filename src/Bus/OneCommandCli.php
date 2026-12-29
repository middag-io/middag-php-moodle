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
use Middag\Framework\Logging\Redactor\DefaultSecretRedactor;
use Middag\Framework\Logging\Redactor\ThrowableTextRedactor;
use Middag\Framework\Runtime\Internal\StandaloneConsole;
use Middag\Moodle\Runtime\Kernel;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Throwable;

/**
 * Runs one command of the plugin's container as the whole of a script, so the
 * script takes only the arguments of the command. An error goes to the error
 * output with only what looks like a secret hidden.
 *
 * @internal
 */
final class OneCommandCli
{
    /**
     * @param string               $entry       the public method that the script called, for the refusal outside a script
     * @param class-string<Kernel> $kernelClass
     * @param string               $id          the service id of the command
     * @param list<string>         $argv
     *
     * @return int the exit code of the command; 1 when it failed, 2 when the call is wrong, 3 when it asked and nobody could answer
     *
     * @throws LogicException outside a CLI script
     */
    public static function run(string $entry, string $kernelClass, string $id, array $argv, ?OutputInterface $output): int
    {
        CliGuard::require($entry);

        $command = $kernelClass::get($id);

        if (!$command instanceof Command) {
            throw new LogicException(sprintf('The service "%s" is not a console command.', $id));
        }

        $output ??= new ConsoleOutput();
        // With nobody at the terminal, a yes or no question receives no, and the code is 3.
        $application = new StandaloneConsole('', new EventDispatcher());
        $application->setAutoExit(false);
        $application->setCatchExceptions(false);
        $application->addCommand($command);
        $application->setDefaultCommand((string) $command->getName(), true);

        try {
            return $application->run(new ArgvInput($argv), $output);
        } catch (Throwable $throwable) {
            $application->renderThrowable(
                (new ThrowableTextRedactor(new DefaultSecretRedactor()))->redact($throwable),
                $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output,
            );

            return $throwable instanceof ExceptionInterface ? Command::INVALID : Command::FAILURE;
        }
    }
}
