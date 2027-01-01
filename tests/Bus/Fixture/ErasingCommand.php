<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Asks before it erases, with yes as the default, as a careless command does.
 *
 * @internal
 */
final class ErasingCommand extends Command
{
    public static int $erased = 0;

    protected function configure(): void
    {
        $this->setName('erase')->addOption('force', null, InputOption::VALUE_NONE);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('force') || (new SymfonyStyle($input, $output))->confirm('Erase everything?', true)) {
            ++self::$erased;
        }

        return self::SUCCESS;
    }
}
