<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Moodle\Bus\OneCommandCli;
use Middag\Moodle\Tests\Bus\Fixture\ErasingCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A script that a schedule runs has nobody to answer: a yes or no question
 * receives no, whatever its default is.
 *
 * @internal
 */
#[CoversClass(OneCommandCli::class)]
#[RunTestsInSeparateProcesses]
final class OneCommandCliTest extends QueueTestCase
{
    /**
     * @param list<string> $options
     */
    #[Test]
    #[TestWith([[], 3, 0])]
    #[TestWith([['--no-interaction'], 3, 0])]
    #[TestWith([['--force'], 0, 1])]
    public function aQuestionThatNobodyAnswersIsANo(array $options, int $expected, int $erased): void
    {
        \define('CLI_SCRIPT', true);
        QueueComposition::install(extra: static function (ContainerBuilder $builder): void {
            $builder->register('test.erase', ErasingCommand::class)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        });
        $output = new BufferedOutput();

        self::assertSame($expected, OneCommandCli::run('OneCommandCliTest', PluginAKernel::class, 'test.erase', ['erase.php', ...$options], $output));
        self::assertSame($erased, ErasingCommand::$erased);
        self::assertSame($expected === 3, str_contains($output->fetch(), 'confirm with --force'));
    }
}
