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
use Middag\Moodle\Tests\Runtime\Fixture\ProductAGreeterFacade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * reset() clears and unbinds the facade slot and keeps the builder.
 *
 * @internal
 */
#[CoversClass(ContainerFactory::class)]
final class ContainerFactoryResetTest extends TestCase
{
    protected function tearDown(): void
    {
        ProductAFacade::setFacadeContainer(null);
    }

    #[Test]
    public function resetClearsAndUnbindsTheFacadeSlotAndKeepsTheBuilder(): void
    {
        $factory = new ContainerFactory(static fn (): ContainerBuilder => FixtureComposition::compile('local_producta'), ProductAFacade::class);
        $factory->build(new MoodleRouter('local_producta'));

        ProductAGreeterFacade::swap(new FixtureGreeter('swapped'));
        self::assertSame('swapped', ProductAGreeterFacade::getFacadeRoot()->greet());

        $factory->reset();

        try {
            ProductAGreeterFacade::getFacadeRoot();
            self::fail('The facade slot must be unbound.');
        } catch (RuntimeException $runtimeException) {
            self::assertStringContainsString('Facade container not set', $runtimeException->getMessage());
        }

        $factory->build(new MoodleRouter('local_producta'));
        self::assertSame('local_producta', ProductAGreeterFacade::getFacadeRoot()->greet());
    }
}
