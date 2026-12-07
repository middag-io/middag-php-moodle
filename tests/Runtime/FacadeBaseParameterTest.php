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
use Middag\Framework\Kernel\Facade\FacadeSwapPass;
use Middag\Framework\Kernel\Facade\HookFacade;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAFacade;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBGreeterFacade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * `MoodleBootstrap` gives the plugin's facade base to the framework as
 * `middag.facade_base`, so `FacadeSwapPass` refuses, at the compile, a facade
 * on the default slot or on another plugin's slot, and lets the plugin's own
 * pass.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class FacadeBaseParameterTest extends TestCase
{
    #[Test]
    public function theBootstrapSetsTheFacadeBaseParameter(): void
    {
        $builder = $this->configured(PluginAFacade::class);

        self::assertSame(PluginAFacade::class, $builder->getParameter(FacadeSwapPass::FACADE_BASE_PARAMETER));
        self::assertFalse($this->configured(null)->hasParameter(FacadeSwapPass::FACADE_BASE_PARAMETER), 'a plugin without facades sets none');
    }

    #[Test]
    public function aFacadeOnThePluginsSlotCompiles(): void
    {
        $builder = $this->withPass(PluginAFacade::class, [PluginAGreeterFacade::class]);
        $builder->compile();

        self::assertTrue($builder->isCompiled());
    }

    /**
     * @param class-string $facade
     */
    #[Test]
    #[DataProvider('foreignSlots')]
    public function aFacadeOnAnotherSlotIsRefusedAtTheCompile(string $facade): void
    {
        $builder = $this->withPass(PluginAFacade::class, [PluginAGreeterFacade::class, $facade]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($facade);

        $builder->compile();
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function foreignSlots(): iterable
    {
        yield 'the default slot' => [DefaultSlotFacade::class];

        yield "another plugin's slot" => [PluginBGreeterFacade::class];

        yield 'the HookFacade without a subclass' => [HookFacade::class];
    }

    private function configured(?string $facadeBase): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        (new MoodleBootstrap('local_plugina', 'local_plugina_failed', facadeBase: $facadeBase))->configure($builder);

        return $builder;
    }

    /**
     * Only the pass under test: the parameter the bootstrap sets and
     * FacadeSwapPass over the facades, with their accessors registered.
     *
     * @param list<class-string> $facades
     */
    private function withPass(string $facadeBase, array $facades): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter(FacadeSwapPass::FACADE_BASE_PARAMETER, $this->configured($facadeBase)->getParameter(FacadeSwapPass::FACADE_BASE_PARAMETER));

        foreach ($facades as $facade) {
            $builder->register($facade::getFacadeAccessor(), stdClass::class);
        }

        FacadeSwapPass::register($builder, $facades);

        return $builder;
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
