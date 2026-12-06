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
use Middag\Framework\Exception\MiddagLifecycleViolationException;
use Middag\Framework\Kernel\Container\EventDispatcherRegistrar;
use Middag\Framework\Kernel\Version\LibraryVersionGuard;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\SeenLibraryVersionNotice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * Kernel::dispatch() keeps the Symfony signature and never wraps an
 * exception; without the framework's dispatcher it names the registrar.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelDispatchTest extends KernelTestCase
{
    #[Test]
    public function aMissingDispatcherNamesTheRegistrar(): void
    {
        FixtureComposition::$builders[ProductAKernel::class] = static function (RouterInterface $router): ContainerBuilder {
            $builder = new ContainerBuilder();
            $builder->register(RouterInterface::class)->setSynthetic(true)->setPublic(true);
            $builder->register(LibraryVersionGuard::class, LibraryVersionGuard::class)
                ->setArguments([new Definition(NullLogger::class), new Definition(SeenLibraryVersionNotice::class)])
                ->setPublic(true);
            $builder->compile();
            $builder->set(RouterInterface::class, $router);

            return $builder;
        };

        try {
            ProductAKernel::dispatch(new stdClass());
            self::fail('A container without the dispatcher must refuse.');
        } catch (MiddagLifecycleViolationException $middagLifecycleViolationException) {
            self::assertStringContainsString(EventDispatcherRegistrar::class . '::register() (or KernelPasses::register())', $middagLifecycleViolationException->getMessage());
        }
    }

    #[Test]
    public function theLogicExceptionIsNotWrapped(): void
    {
        $failure = new LogicException('listener failed');
        ProductAKernel::container()->get(EventDispatcherRegistrar::SERVICE_ID)
            ->addListener('fixture.event', static fn (): never => throw $failure);

        try {
            ProductAKernel::dispatch(new stdClass(), 'fixture.event');
            self::fail('The listener exception must propagate.');
        } catch (LogicException $logicException) {
            self::assertSame($failure, $logicException);
        }
    }

    #[Test]
    public function theEventNameReachesTheListeners(): void
    {
        $event = new stdClass();
        ProductAKernel::container()->get(EventDispatcherRegistrar::SERVICE_ID)
            ->addListener('fixture.named', static function (stdClass $received): void {
                $received->seen = true;
            });

        self::assertSame($event, ProductAKernel::dispatch($event, 'fixture.named'));
        self::assertTrue($event->seen ?? false);
    }
}
