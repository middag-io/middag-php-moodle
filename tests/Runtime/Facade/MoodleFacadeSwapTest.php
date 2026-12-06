<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Facade;

use InvalidArgumentException;
use LogicException;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\GreeterConsumer;
use Middag\Moodle\Tests\Runtime\Fixture\GreeterController;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;

/**
 * A swap rebinds every later resolution of a facade accessor: the facade
 * root, `Kernel::get()` and an action argument. An object built before it
 * keeps the original.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class MoodleFacadeSwapTest extends EntryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        EntryComposition::install(ProductAKernel::class, 'local_producta', static function (ContainerBuilder $builder): void {
            $builder->register(GreeterController::class, GreeterController::class)->setAutowired(true)->setAutoconfigured(true)->addTag('controller.service_arguments');
            $builder->register(GreeterConsumer::class, GreeterConsumer::class)->setAutowired(true)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        }, routes: ['greet' => ['/greet', [GreeterController::class, 'greet']]]);
    }

    #[Test]
    public function aSwapReachesTheFacadeAndKernelGet(): void
    {
        ProductAKernel::init();
        $swapped = new FixtureGreeter('swapped');

        ProductAGreeterFacade::swap($swapped);

        self::assertSame('swapped', ProductAGreeterFacade::greet());
        self::assertSame($swapped, ProductAKernel::get(FixtureGreeter::class));
    }

    #[Test]
    public function aSwapReachesAnActionArgument(): void
    {
        ProductAKernel::init();
        ProductAKernel::swap(FixtureGreeter::class, new FixtureGreeter('swapped'));

        self::assertSame('swapped', ProductAKernel::handleRequest(Request::create('/greet'))->getContent());
    }

    #[Test]
    public function aNonAccessorIsRefused(): void
    {
        ProductAKernel::init();

        $this->expectException(LogicException::class);
        ProductAKernel::swap(GreeterConsumer::class, new GreeterConsumer(new FixtureGreeter()));
    }

    #[Test]
    public function aWrongTypeIsRefused(): void
    {
        ProductAKernel::init();

        $this->expectException(InvalidArgumentException::class);
        ProductAKernel::swap(FixtureGreeter::class, new stdClass());
    }

    #[Test]
    public function aServiceBuiltBeforeKeepsTheOriginal(): void
    {
        $before = ProductAKernel::get(GreeterConsumer::class);
        $original = $before->greeter;

        ProductAKernel::swap(FixtureGreeter::class, new FixtureGreeter('swapped'));

        self::assertSame($original, $before->greeter);
        self::assertSame('local_producta', $before->greeter->greet());
    }
}
