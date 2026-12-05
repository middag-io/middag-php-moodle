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

use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * `kernel.debug` is the value of `MoodleContainerCache::debug()`: true only
 * with `debugdisplay` on and `debugging('', DEBUG_DEVELOPER)` true, which
 * holds for `$CFG->debug` of `-1`, at least `DEBUG_DEVELOPER`, and for a user
 * listed in `debugusers`; false otherwise.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
#[CoversClass(MoodleContainerCache::class)]
final class MoodleBootstrapDebugTest extends TestCase
{
    private mixed $savedConfig = null;

    private mixed $savedUser = null;

    protected function setUp(): void
    {
        global $CFG, $USER;

        $this->savedConfig = $CFG ?? null;
        $this->savedUser = $USER ?? null;
        $CFG = new stdClass();
        $CFG->wwwroot = 'https://moodle.example';

        $USER = (object) ['id' => 7];
        unset($GLOBALS['__middag_test_debug_level'], $GLOBALS['__middag_test_debugusers']);
    }

    protected function tearDown(): void
    {
        global $CFG, $USER;

        $CFG = $this->savedConfig;
        $USER = $this->savedUser;
        unset($GLOBALS['__middag_test_debug_level'], $GLOBALS['__middag_test_debugusers']);
    }

    /**
     * @param list<int> $debugUsers
     */
    #[Test]
    #[DataProvider('settings')]
    public function kernelDebugFollowsDisplayAndDeveloperDebugging(bool $display, int $level, array $debugUsers, bool $expected): void
    {
        global $CFG;

        $CFG->debugdisplay = $display;
        $GLOBALS['__middag_test_debug_level'] = $level;
        $GLOBALS['__middag_test_debugusers'] = $debugUsers;

        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        self::assertSame($expected, $builder->getParameter('kernel.debug'));
        self::assertSame($expected, MoodleContainerCache::debug());
    }

    /**
     * @return iterable<string, array{bool, int, list<int>, bool}>
     */
    public static function settings(): iterable
    {
        yield 'level -1 shown' => [true, -1, [], true];

        yield 'DEBUG_DEVELOPER shown' => [true, DEBUG_DEVELOPER, [], true];

        yield 'above DEBUG_DEVELOPER shown' => [true, DEBUG_DEVELOPER + 1, [], true];

        yield 'a listed debug user shown' => [true, 15, [7], true];

        yield 'an unlisted user below developer level' => [true, 15, [8], false];

        yield 'level -1 but not displayed' => [false, -1, [], false];

        yield 'DEBUG_DEVELOPER but not displayed' => [false, DEBUG_DEVELOPER, [], false];

        yield 'a listed debug user but not displayed' => [false, 15, [7], false];
    }

    #[Test]
    public function noDisplaySettingMeansNoDebug(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        self::assertFalse($builder->getParameter('kernel.debug'));
    }
}
