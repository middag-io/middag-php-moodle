<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime;

use core\check\result;
use Middag\Moodle\Runtime\MoodleStartCheck;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

/**
 * @internal
 */
#[CoversClass(MoodleStartCheck::class)]
#[RunTestsInSeparateProcesses]
final class MoodleStartCheckTest extends KernelTestCase
{
    #[Test]
    public function aPluginThatStartsIsOk(): void
    {
        self::assertSame(result::OK, (new MoodleStartCheck(PluginAKernel::class))->get_result()->get_status());
    }

    #[Test]
    public function aPluginThatDoesNotStartIsAnErrorWithNoMessageOfTheCause(): void
    {
        FixtureComposition::$builders[PluginBKernel::class] = static fn (): never => throw new RuntimeException('the key is abc123');

        $log = tempnam(sys_get_temp_dir(), 'log');
        $previous = ini_set('error_log', (string) $log);

        $result = (new MoodleStartCheck(PluginBKernel::class))->get_result();

        ini_set('error_log', (string) $previous);
        self::assertStringContainsString('abc123', (string) file_get_contents((string) $log));
        unlink((string) $log);

        self::assertSame(result::ERROR, $result->get_status());
        self::assertStringContainsString('RuntimeException', $result->get_details());
        self::assertStringNotContainsString('abc123', $result->get_summary() . $result->get_details());
    }
}
