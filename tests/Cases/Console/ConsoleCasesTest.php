<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Console;

use Middag\Framework\Tests\Cases\Applications;
use Middag\Framework\Tests\Cases\Console\ConsoleAdapter;
use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use Middag\Moodle\Tests\Cases\Host\SiteProcess;

/** @internal */
final class ConsoleCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'console';
    }

    protected static function known(): array
    {
        return self::ofTheFramework('c05', 'c11') + [
            'c03' => new Known(Outcome::NotHere, 'Nobody runs step 1: a command of a plugin is a file of its own, and PHP answers when there is no such file.', notRun: [1]),
            'c04' => new Known(Outcome::Fails, 'With nobody to answer, the question takes the default that the command says, which here is a no. Nothing is erased, the command ends as one that worked, and no option is named.', [1 => ['code', 'err']]),
        ];
    }

    protected function adapter(array $suite, array $case, string $path): ConsoleAdapter
    {
        Applications::$processes['console'] = __DIR__ . '/console.php';
        SiteProcess::application($this->project->directory, ['environment' => 'prod']);

        return new ConsoleAdapter($suite, $this->project->directory);
    }
}
