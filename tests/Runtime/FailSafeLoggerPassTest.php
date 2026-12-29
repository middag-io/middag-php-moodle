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

use Closure;
use Middag\Framework\Logging\FailSafeLogger;
use Middag\Moodle\Logging\MoodleLogger;
use Middag\Moodle\Runtime\Container\FailSafeLoggerPass;
use Middag\Moodle\Runtime\Container\FailSafeLoggerReferencesPass;
use Middag\Moodle\Tests\Logging\ErrorLogCapture;
use Middag\Moodle\Tests\Logging\Fixture\ThrowingLogger;
use Middag\Moodle\Tests\Runtime\Fixture\LoggerUser;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Each way in which a plugin gives its logger compiles, and who asks for it
 * receives one that does not fail.
 *
 * @internal
 */
#[CoversClass(FailSafeLoggerPass::class)]
#[CoversClass(FailSafeLoggerReferencesPass::class)]
final class FailSafeLoggerPassTest extends TestCase
{
    protected function setUp(): void
    {
        RecordingLogger::$records = [];
    }

    /**
     * @param Closure(ContainerBuilder): void $bind
     */
    #[Test]
    #[DataProvider('ways')]
    public function whoWritesNeverReceivesTheFailure(Closure $bind, ?string $given): void
    {
        $container = self::dumped($bind);

        if ($given !== null) {
            $container->set($given, new ThrowingLogger());
        }

        $logged = ErrorLogCapture::during(static fn () => self::user($container)->logger->warning('order_failed'));

        self::assertStringContainsString('A line of level "warning" was not written', $logged);
    }

    /**
     * @return iterable<string, array{Closure(ContainerBuilder): void, null|string}>
     */
    public static function ways(): iterable
    {
        $class = static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, ThrowingLogger::class)->setPublic(true);
        };

        yield 'a class' => [$class, null];

        yield 'a private class' => [static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, ThrowingLogger::class);
        }, null];

        yield 'a class, replaced in the ready container' => [static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, NullLogger::class)->setPublic(true);
        }, LoggerInterface::class];

        yield 'synthetic' => [static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class)->setSynthetic(true)->setPublic(true);
        }, LoggerInterface::class];

        yield 'synthetic, with its class' => [static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, LoggerInterface::class)->setSynthetic(true)->setPublic(true);
        }, LoggerInterface::class];

        yield 'an alias of a synthetic' => [static function (ContainerBuilder $builder): void {
            $builder->register('plugin.logger')->setSynthetic(true)->setPublic(true);
            $builder->setAlias(LoggerInterface::class, 'plugin.logger')->setPublic(true);
        }, 'plugin.logger'];

        yield 'an alias of a class' => [static function (ContainerBuilder $builder): void {
            $builder->register('plugin.logger', ThrowingLogger::class);
            $builder->setAlias(LoggerInterface::class, 'plugin.logger');
        }, null];

        yield 'a decorator of the plugin' => [static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, NullLogger::class)->setPublic(true);
            $builder->register('plugin.decorator', ThrowingLogger::class)->setDecoratedService(LoggerInterface::class);
        }, null];

        yield 'a class, from a pass of the plugin' => [self::fromAPass(static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, ThrowingLogger::class);
        }), null];

        yield 'a decorator, from a pass of the plugin' => [static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, NullLogger::class)->setPublic(true);
            self::fromAPass(static function (ContainerBuilder $builder): void {
                $builder->register('plugin.decorator', ThrowingLogger::class)->setDecoratedService(LoggerInterface::class);
            })($builder);
        }, null];
    }

    #[Test]
    public function theLoggerGivenToTheReadyContainerReceivesTheLines(): void
    {
        foreach ([true, false] as $synthetic) {
            $container = self::dumped(static function (ContainerBuilder $builder) use ($synthetic): void {
                $builder->register(LoggerInterface::class, NullLogger::class)->setSynthetic($synthetic)->setPublic(true);
            });
            $container->set(LoggerInterface::class, new RecordingLogger());
            self::user($container)->logger->info('order_paid');
        }

        self::assertSame(['order_paid', 'order_paid'], array_column(RecordingLogger::$records, 'message'));
    }

    #[Test]
    public function whoAsksForTheTargetOfAnAliasReceivesItsClass(): void
    {
        $container = self::dumped(static function (ContainerBuilder $builder): void {
            $builder->register('plugin.logger', NullLogger::class);
            $builder->setAlias(LoggerInterface::class, 'plugin.logger');
            $builder->register('other', LoggerUser::class)->setArguments([new Reference('plugin.logger')])->setPublic(true);
        });
        $other = $container->get('other');

        self::assertInstanceOf(LoggerUser::class, $other);
        self::assertInstanceOf(NullLogger::class, $other->logger);
        self::assertInstanceOf(FailSafeLogger::class, self::user($container)->logger);
    }

    #[Test]
    public function theLoggerOfTheLibraryStaysAsItIs(): void
    {
        $container = self::dumped(static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, MoodleLogger::class);
        });

        self::assertInstanceOf(MoodleLogger::class, self::user($container)->logger);
    }

    #[Test]
    public function withNoLoggerNothingIsAdded(): void
    {
        $container = self::dumped(static function (ContainerBuilder $builder): void {
            $builder->removeDefinition('user');
        });

        self::assertFalse($container->has(FailSafeLoggerPass::ID));
    }

    /**
     * @param Closure(ContainerBuilder): void $bind
     *
     * @return Closure(ContainerBuilder): void
     */
    private static function fromAPass(Closure $bind): Closure
    {
        return static function (ContainerBuilder $builder) use ($bind): void {
            $builder->addCompilerPass(new readonly class($bind) implements CompilerPassInterface {
                /** @param Closure(ContainerBuilder): void $bind */
                public function __construct(private Closure $bind) {}

                public function process(ContainerBuilder $container): void
                {
                    ($this->bind)($container);
                }
            });
        };
    }

    private static function user(Container $container): LoggerUser
    {
        $user = $container->get('user');
        self::assertInstanceOf(LoggerUser::class, $user);

        return $user;
    }

    /**
     * As a plugin has it: only a dumped container accepts another object for a class.
     *
     * @param Closure(ContainerBuilder): void $bind
     */
    private static function dumped(Closure $bind): Container
    {
        $builder = new ContainerBuilder();
        $builder->register('user', LoggerUser::class)->setAutowired(true)->setPublic(true);
        $bind($builder);
        $builder->addCompilerPass(new FailSafeLoggerPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, FailSafeLoggerPass::PRIORITY);
        $builder->addCompilerPass(new FailSafeLoggerReferencesPass(), PassConfig::TYPE_BEFORE_REMOVING);
        $builder->compile();

        $class = 'FailSafeLoggerContainer' . bin2hex(random_bytes(6));
        $code = (new PhpDumper($builder))->dump(['class' => $class]);
        self::assertIsString($code);
        eval(substr($code, strlen('<?php')));

        $container = new $class();
        self::assertInstanceOf(Container::class, $container);

        return $container;
    }
}
