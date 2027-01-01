<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime;

use core\task\adhoc_task;
use core\task\manager as task_manager;
use InvalidArgumentException;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityChecker;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The capability map is the consumer's: `configure()` accepts a builder
 * without it, and the compile fails naming the checker and the map.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class MoodleCapabilityMapWiringTest extends TestCase
{
    #[Test]
    public function aBuildWithoutTheMapFailsAndNamesTheCheckerAndTheMap(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(RouterInterface::class)->setSynthetic(true);
        $facades = FrameworkDefaults::register($builder);

        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);
        KernelPasses::register($builder, $facades);

        try {
            $builder->compile();
            self::fail('A build without the capability map must fail.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertStringContainsString(MoodleCapabilityMap::class, $invalidArgumentException->getMessage());
            self::assertStringContainsString('CapabilityChecker', $invalidArgumentException->getMessage());
        }
    }

    #[Test]
    public function theConsumersMapReachesTheChecker(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);

        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        $checker = $builder->findDefinition(CapabilityCheckerInterface::class);
        self::assertSame(MoodleCapabilityChecker::class, $checker->getClass());
        self::assertSame(MoodleCapabilityMap::class, (string) $checker->getArgument(0));
    }

    #[Test]
    public function theLineOfThePluginsLoggerSaysWhoActed(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
        $builder->register(RouterInterface::class)->setSynthetic(true);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);
        $facades = FrameworkDefaults::register($builder);
        KernelPasses::register($builder, $facades);
        $builder->setAlias('test.logger', LoggerInterface::class)->setPublic(true);
        $builder->compile();

        require_once __DIR__ . '/../stubs/support/msg-file.php';
        $task = new class extends adhoc_task {
            public function execute(): void {}
        };
        $task->set_userid(42);
        task_manager::$runningtask = $task;
        unset($GLOBALS['__middag_test_debugging']);

        try {
            $logger = $builder->get('test.logger');
            self::assertInstanceOf(LoggerInterface::class, $logger);
            $logger->error('a_line');
        } finally {
            task_manager::$runningtask = null;
        }

        self::assertStringContainsString('"actorId":42', implode(' ', array_column($GLOBALS['__middag_test_debugging'] ?? [], 'message')));
    }
}
