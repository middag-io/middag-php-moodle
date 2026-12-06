<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Composition;

use Middag\Moodle\Http\Routing\MoodleRouter;
use Middag\Moodle\Runtime\ContainerFactory;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Tests\Runtime\Fixture\DumpDirectory;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAFacade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A warm boot instantiates the dumped class and resolves the same services
 * as the cold build; the root's build() returns a ContainerInterface on both
 * paths.
 *
 * @internal
 */
#[CoversClass(MoodleContainerCache::class)]
#[CoversClass(ContainerFactory::class)]
#[RunTestsInSeparateProcesses]
final class WarmBootParityTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = DumpDirectory::create();
    }

    protected function tearDown(): void
    {
        ProductAFacade::setFacadeContainer(null);
        DumpDirectory::remove($this->directory);
    }

    #[Test]
    public function aWarmBootInstantiatesTheDumpedClass(): void
    {
        $cache = $this->cache();
        $cache->dump(FixtureComposition::compile('local_producta'));

        $warm = $cache->load();

        self::assertInstanceOf(ContainerInterface::class, $warm);
        self::assertSame($cache->className(), $warm::class);
    }

    #[Test]
    public function coldAndWarmResolveTheSameServices(): void
    {
        $cold = FixtureComposition::compile('local_producta');
        $cache = $this->cache();
        $cache->dump($cold);

        $warm = $cache->load();

        self::assertNotNull($warm);

        foreach ([FixtureGreeter::class, LoggerInterface::class, 'event_dispatcher', 'http_kernel'] as $id) {
            self::assertTrue($cold->has($id), $id);
            self::assertTrue($warm->has($id), $id);
            self::assertSame($cold->get($id)::class, $warm->get($id)::class, $id);
        }

        self::assertFalse($warm->has('fixture.private'));
        self::assertSame($cold->get(FixtureGreeter::class)->greet(), $warm->get(FixtureGreeter::class)->greet());
    }

    #[Test]
    public function buildReturnsAContainerInterfaceOnBothPaths(): void
    {
        $cache = $this->cache();
        $root = static function () use ($cache): ContainerInterface {
            $warm = $cache->load();

            if ($warm instanceof ContainerInterface) {
                return $warm;
            }

            $builder = FixtureComposition::compile('local_producta');
            $cache->dump($builder);

            return $builder;
        };

        $cold = (new ContainerFactory($root, ProductAFacade::class))->build(new MoodleRouter('local_producta'));
        $warm = (new ContainerFactory($root, ProductAFacade::class))->build(new MoodleRouter('local_producta'));

        self::assertInstanceOf(ContainerInterface::class, $cold);
        self::assertInstanceOf(ContainerInterface::class, $warm);
        self::assertNotSame($cold::class, $warm::class);
        self::assertSame($cache->className(), $warm::class);
    }

    private function cache(): MoodleContainerCache
    {
        return new MoodleContainerCache('local_producta', 'test', false, '2026120500', $this->directory);
    }
}
