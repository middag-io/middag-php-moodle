<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

use core\cron;
use core\session\manager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** The worker of Moodle, under the name that the programs with no host call: its options say nothing here. */
#[AsCommand('messenger:consume')]
final class AdhocCommand extends Command
{
    protected function configure(): void
    {
        $this->ignoreValidationErrors();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        global $USER;

        $before = $USER;
        ob_start();

        try {
            // In the second after the one of the work: Moodle takes what was due before.
            cron::run_adhoc_tasks(time() + 1, 0, false);
        } finally {
            $output->write((string) ob_get_clean());
            manager::set_user($before);
        }

        return Command::SUCCESS;
    }
}
