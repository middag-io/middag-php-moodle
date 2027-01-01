<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Composition;

use Closure;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Bus\Contract\UserContextResolverInterface;
use Middag\Framework\Database\Contract\TransactionManagerInterface;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Framework\Logging\Contract\ActorResolverInterface;
use Middag\Framework\Logging\LogTrace;
use Middag\Framework\Shared\Contract\InputTimeZoneProviderInterface;
use Middag\Framework\Shared\Date\UtcInputTimeZoneProvider;
use Middag\Moodle\Database\AfterCommit;
use Middag\Moodle\Database\TransactionManager;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\MoodleInputTimeZoneProvider;
use Middag\Moodle\Logging\MoodleActorResolver;
use Middag\Moodle\Runtime\Container\MoodleLogTracePass;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Runtime\Fixture\LogInAMessage;
use Middag\Moodle\Tests\Runtime\Fixture\LogInAMessageHandler;
use Middag\Moodle\Tests\Runtime\Fixture\PluginUserContext;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Contracts\Cache\CacheInterface;
use WeakReference;

/**
 * `FrameworkDefaults::register()` before the Moodle bootstrap, which is the order
 * of the composition root, or after it: the plugin gets the same services, and
 * what the plugin bound stays.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
#[CoversClass(MoodleLogTracePass::class)]
final class BothOrdersTest extends TestCase
{
    private mixed $user = null;

    private mixed $database = null;

    protected function setUp(): void
    {
        $this->user = $GLOBALS['USER'] ?? null;
        $this->database = $GLOBALS['DB'] ?? null;
        $GLOBALS['USER'] = (object) ['id' => 42, 'timezone' => 'America/Sao_Paulo'];
        $GLOBALS['DB'] = $this->createStub(moodle_database::class);
        PluginUserContext::$userId = 'plugin-7';
        LogInAMessageHandler::$line = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['USER'] = $this->user;
        $GLOBALS['DB'] = $this->database;
    }

    /**
     * Any service, and not only the ones known to have failed.
     */
    #[Test]
    public function theTwoOrdersGiveTheSameServices(): void
    {
        [$defaults, $moodle] = array_map($this->build(...), [true, false]);

        foreach ($moodle->getServiceIds() as $id) {
            if ($id !== 'service_container') {
                self::assertEquals($moodle->findDefinition($id), $defaults->findDefinition($id), $id);
            }
        }

        self::assertEquals($moodle->getParameterBag()->all(), $defaults->getParameterBag()->all());
    }

    #[Test]
    #[DataProvider('provideOrders')]
    public function moodleAnswersForWhatThePluginDidNotBind(bool $defaultsFirst): void
    {
        $builder = $this->build($defaultsFirst);
        self::assertSame(MoodleActorResolver::class, $builder->findDefinition(ActorResolverInterface::class)->getClass());
        self::assertSame(MoodleInputTimeZoneProvider::class, $builder->findDefinition(InputTimeZoneProviderInterface::class)->getClass());
        self::assertSame(TransactionManager::class, $builder->findDefinition(TransactionManagerInterface::class)->getClass());

        $line = $this->compile($builder)->get(LogTrace::class)->of('order_paid');

        self::assertSame(42, $line['actorId'] ?? null);
        self::assertSame('staging', $line['environment']);
    }

    /**
     * What a transaction may still undo never goes to the cache.
     */
    #[Test]
    #[DataProvider('provideOrders')]
    public function theCacheStaysOutOfAnOpenTransaction(bool $defaultsFirst): void
    {
        $builder = $this->build($defaultsFirst, after: static function (ContainerBuilder $builder): void {
            // The cache area, bound where the composition root binds it.
            $builder->register('cache.app', ArrayAdapter::class);
        });
        $cache = $this->compile($builder)->get(CacheInterface::class);
        self::assertInstanceOf(CacheInterface::class, $cache);
        $queue = AfterCommit::queue($GLOBALS['DB']);

        $queue->open();
        $cache->get('total', static fn (): int => 1);
        $queue->rollback();

        self::assertSame(2, $cache->get('total', static fn (): int => 2));
        self::assertSame(2, $cache->get('total', static fn (): int => 3), 'out of a transaction it is kept');
    }

    /**
     * @param int $place 0 before the two calls, 1 between them, 2 after them
     */
    #[Test]
    #[DataProvider('providePlaces')]
    public function whatThePluginBoundStays(bool $defaultsFirst, int $place): void
    {
        $bind = static function (ContainerBuilder $builder): void {
            $builder->register(ActorResolverInterface::class, stdClass::class);
            $builder->register(InputTimeZoneProviderInterface::class, stdClass::class);
            $builder->register(TransactionManagerInterface::class, stdClass::class);
            $builder->setDefinition(UserContextResolverInterface::class, new Definition(PluginUserContext::class));
            $builder->register('cache.app', ArrayAdapter::class);
            $builder->setParameter(LogTrace::VERSION_PARAMETER, '7.1');
        };
        $builder = $this->build($defaultsFirst, ...[['before' => $bind], ['between' => $bind], ['after' => $bind]][$place]);

        self::assertSame(stdClass::class, $builder->findDefinition(ActorResolverInterface::class)->getClass());
        self::assertSame(stdClass::class, $builder->findDefinition(InputTimeZoneProviderInterface::class)->getClass());
        self::assertSame(ArrayAdapter::class, $builder->findDefinition('cache.app')->getClass());
        self::assertSame(stdClass::class, $builder->findDefinition(TransactionManagerInterface::class)->getClass());

        // They are no real services: only the log is asked.
        $builder->removeDefinition(ActorResolverInterface::class);
        $builder->register(ActorResolverInterface::class, MoodleActorResolver::class);
        $builder->register(InputTimeZoneProviderInterface::class, MoodleInputTimeZoneProvider::class);
        $line = $this->compile($builder)->get(LogTrace::class)->of('order_paid');

        self::assertSame('plugin-7', $line['actorId'] ?? null);
        self::assertSame('7.1', $line['version']);
    }

    /**
     * A scheduled task of Moodle has no person: the message in hand says it.
     */
    #[Test]
    #[DataProvider('providePlaces')]
    public function aLineOfQueuedWorkNamesThePersonOfTheMessage(bool $defaultsFirst, int $place): void
    {
        PluginUserContext::$userId = null;
        $bind = static function (ContainerBuilder $builder): void {
            $builder->register(UserContextResolverInterface::class, PluginUserContext::class);
        };
        $builder = $this->build($defaultsFirst, ...[['before' => $bind], ['between' => $bind], ['after' => $bind]][$place]);
        $builder->register(LogInAMessageHandler::class, LogInAMessageHandler::class)->setAutoconfigured(true)->setAutowired(true);

        $this->compile($builder)->get('test.bus')->dispatch(new LogInAMessage(), [new ReceivedStamp('async'), new UserContextStamp(7)]);

        self::assertSame(7, LogInAMessageHandler::$line['actorId'] ?? null);
    }

    /**
     * Who acted is asked through the container, and who keeps a logger must not keep
     * the whole container with it.
     */
    #[Test]
    public function whoKeepsTheTraceOfTheLogDoesNotKeepTheContainer(): void
    {
        $builder = $this->compile($this->build(false, before: static function (ContainerBuilder $builder): void {
            $builder->register(UserContextResolverInterface::class, PluginUserContext::class);
        }));

        // As a page starts: from the container on disk.
        $class = 'KeptTraceContainer' . bin2hex(random_bytes(4));
        eval(substr((string) (new PhpDumper($builder))->dump(['class' => $class]), 5));
        $container = new $class();

        $trace = $container->get(LogTrace::class);
        self::assertInstanceOf(LogTrace::class, $trace);
        self::assertSame('plugin-7', $trace->of('order_paid')['actorId'] ?? null);

        $reference = WeakReference::create($container);
        unset($container);
        gc_collect_cycles();

        self::assertNull($reference->get());
        self::assertSame('staging', $trace->of('after_the_end')['environment'], 'the line is still written');
    }

    /**
     * The class of the framework's default, under the id, is a choice too.
     */
    #[Test]
    #[DataProvider('providePlaces')]
    public function aPluginMayKeepUtc(bool $defaultsFirst, int $place): void
    {
        $bind = static function (ContainerBuilder $builder): void {
            $builder->register(InputTimeZoneProviderInterface::class, UtcInputTimeZoneProvider::class);
        };
        $builder = $this->build($defaultsFirst, ...[['before' => $bind], ['between' => $bind], ['after' => $bind]][$place]);

        self::assertSame(UtcInputTimeZoneProvider::class, $builder->findDefinition(InputTimeZoneProviderInterface::class)->getClass());
    }

    /**
     * @return iterable<string, array{bool, int}>
     */
    public static function providePlaces(): iterable
    {
        foreach (self::provideOrders() as $name => [$first]) {
            foreach (['before the two', 'between them', 'after the two'] as $place => $where) {
                yield $name . ', bound ' . $where => [$first, $place];
            }
        }
    }

    #[Test]
    #[DataProvider('provideOrders')]
    public function aLogTraceOfThePluginIsNotTouched(bool $defaultsFirst): void
    {
        $builder = $this->build($defaultsFirst, before: static function (ContainerBuilder $builder): void {
            $builder->register(LogTrace::class, stdClass::class);
        });

        self::assertSame(stdClass::class, $builder->getDefinition(LogTrace::class)->getClass());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function provideOrders(): iterable
    {
        yield 'the defaults first' => [true];

        yield 'the bootstrap first' => [false];
    }

    /**
     * @param null|Closure(ContainerBuilder): void $before
     * @param null|Closure(ContainerBuilder): void $between
     * @param null|Closure(ContainerBuilder): void $after
     */
    private function build(bool $defaultsFirst, ?Closure $before = null, ?Closure $between = null, ?Closure $after = null): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'staging');
        $builder->register(RouterInterface::class)->setSynthetic(true);
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
        $calls = [
            static fn (): array => FrameworkDefaults::register($builder),
            static fn () => (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder),
        ];
        [$first, $second] = $defaultsFirst ? $calls : array_reverse($calls);

        $before?->__invoke($builder);
        $first();
        $between?->__invoke($builder);
        $second();
        $after?->__invoke($builder);

        return $builder;
    }

    private function compile(ContainerBuilder $builder): ContainerBuilder
    {
        KernelPasses::register($builder);
        $builder->setAlias('test.bus', MessageBusInterface::class)->setPublic(true);
        $builder->getDefinition(LogTrace::class)->setPublic(true);
        $builder->getAlias(CacheInterface::class)->setPublic(true);
        $builder->compile();

        return $builder;
    }
}
