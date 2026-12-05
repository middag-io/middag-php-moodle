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

use Middag\Moodle\Http\Routing\MoodleRouter;
use Middag\Moodle\Runtime\ContainerFactory;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAFacade;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBFacade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The container seam is an instance of each kernel.
 *
 * @internal
 */
#[CoversClass(ContainerFactory::class)]
final class ContainerFactorySeamTest extends TestCase
{
    protected function tearDown(): void
    {
        ProductAFacade::setFacadeContainer(null);
        ProductBFacade::setFacadeContainer(null);
    }

    #[Test]
    public function theSeamAcceptsABuilderAndADumpedContainer(): void
    {
        $compiled = FixtureComposition::compile('local_producta');
        $dumped = new Container();

        self::assertSame($compiled, (new ContainerFactory(static fn (): ContainerBuilder => $compiled, ProductAFacade::class))->build(new MoodleRouter('local_producta')));
        self::assertSame($dumped, (new ContainerFactory(static fn (): Container => $dumped, ProductAFacade::class))->build(new MoodleRouter('local_producta')));
    }

    #[Test]
    public function theContainerIsBuiltOncePerKernel(): void
    {
        $calls = 0;
        $factory = new ContainerFactory(static function () use (&$calls): ContainerInterface {
            ++$calls;

            return new Container();
        }, ProductAFacade::class);

        $first = $factory->build(new MoodleRouter('local_producta'));

        self::assertSame($first, $factory->build(new MoodleRouter('local_producta')));
        self::assertSame($first, $factory->container());
        self::assertSame(1, $calls);
    }

    #[Test]
    public function twoKernelsHoldTwoContainers(): void
    {
        $a = new ContainerFactory(static fn (): ContainerBuilder => FixtureComposition::compile('local_producta'), ProductAFacade::class);
        $b = new ContainerFactory(static fn (): ContainerBuilder => FixtureComposition::compile('local_productb'), ProductBFacade::class);

        $containerA = $a->build(new MoodleRouter('local_producta'));
        $containerB = $b->build(new MoodleRouter('local_productb'));

        self::assertNotSame($containerA, $containerB);
        self::assertSame('local_producta', $containerA->get(FixtureGreeter::class)->greet());
        self::assertSame('local_productb', $containerB->get(FixtureGreeter::class)->greet());
    }

    #[Test]
    public function resetDiscardsTheContainerAndKeepsTheBuilder(): void
    {
        $calls = 0;
        $factory = new ContainerFactory(static function () use (&$calls): ContainerInterface {
            ++$calls;

            return new Container();
        }, ProductAFacade::class);

        $first = $factory->build(new MoodleRouter('local_producta'));
        $factory->reset();

        self::assertNull($factory->container());

        $second = $factory->build(new MoodleRouter('local_producta'));

        self::assertNotSame($first, $second);
        self::assertSame(2, $calls);
    }

    #[Test]
    public function noStaticContainerExists(): void
    {
        foreach ((new ReflectionClass(ContainerFactory::class))->getProperties() as $property) {
            self::assertFalse($property->isStatic(), $property->getName() . ' is static');
        }
    }
}
