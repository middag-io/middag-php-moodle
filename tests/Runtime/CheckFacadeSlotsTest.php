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

use LogicException;
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Framework\Kernel\Facade\HookFacade;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAGreeterFacade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * `MoodleBootstrap::checkFacadeSlots()` refuses a facade class on the default
 * slot, naming the plugin and the class, and lets the plugin's own slot pass.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class CheckFacadeSlotsTest extends TestCase
{
    #[Test]
    #[DoesNotPerformAssertions]
    public function aFacadeOnThePluginsSlotPasses(): void
    {
        (new MoodleBootstrap('local_plugina', 'local_plugina_failed'))->checkFacadeSlots([PluginAGreeterFacade::class]);
    }

    #[Test]
    public function aFacadeOnTheDefaultSlotIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The plugin local_plugina has the facade ' . DefaultSlotFacade::class . ' on the default slot ' . AbstractFacade::class);

        (new MoodleBootstrap('local_plugina', 'local_plugina_failed'))->checkFacadeSlots([PluginAGreeterFacade::class, DefaultSlotFacade::class]);
    }

    #[Test]
    public function theHookFacadeWithoutASubclassIsRefusedWithTheHint(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('with a subclass of ' . HookFacade::class);

        (new MoodleBootstrap('local_plugina', 'local_plugina_failed'))->checkFacadeSlots((static function (): iterable {
            yield HookFacade::class;
        })());
    }
}

/**
 * A facade that keeps the default slot.
 *
 * @internal
 */
final class DefaultSlotFacade extends AbstractFacade
{
    public static function getFacadeAccessor(): string
    {
        return 'fixture.default';
    }
}
