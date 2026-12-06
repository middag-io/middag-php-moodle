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

use Middag\Moodle\Bus\MoodleAdhocTransportFactory;
use Middag\Moodle\Bus\MoodleFailureTransportFactory;
use Middag\Moodle\Bus\MoodleUserContextMiddleware;
use Middag\Moodle\Runtime\Container\MoodleHostEntryPass;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * `MoodleBootstrap::configure()` registers the two transport factories and the
 * tagging pass puts the user middleware between the failed-message processing
 * and the sending of every bus, before `MessengerPass` reads the list.
 *
 * @internal
 */
#[CoversClass(MoodleHostEntryPass::class)]
final class MessengerWiringTest extends TestCase
{
    #[Test]
    public function theUserMiddlewareSitsBetweenFailedMessageProcessingAndSendMessage(): void
    {
        $container = new ContainerBuilder();
        $container->register('messenger.bus.default', stdClass::class)->addTag('messenger.bus');
        $container->setParameter('messenger.bus.default.middleware', [
            ['id' => 'add_bus_name_stamp_middleware', 'arguments' => ['messenger.bus.default']],
            ['id' => 'failed_message_processing_middleware'],
            ['id' => 'send_message', 'arguments' => [false]],
            ['id' => 'handle_message', 'arguments' => [false]],
        ]);

        (new MoodleHostEntryPass())->process($container);

        $middleware = $container->getParameter('messenger.bus.default.middleware');
        self::assertIsArray($middleware);
        self::assertSame(
            ['add_bus_name_stamp_middleware', 'failed_message_processing_middleware', MoodleUserContextMiddleware::ID, 'send_message', 'handle_message'],
            array_column($middleware, 'id'),
        );

        // A second run adds nothing.
        (new MoodleHostEntryPass())->process($container);

        self::assertCount(5, $container->getParameter('messenger.bus.default.middleware'));
    }

    #[Test]
    public function theTransportFactoriesAreRegistered(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class)->setArguments([[]]);
        (new MoodleBootstrap('local_producta', 'local_producta_failed'))->configure($builder);

        foreach ([MoodleAdhocTransportFactory::class, MoodleFailureTransportFactory::class] as $factory) {
            self::assertTrue($builder->getDefinition($factory)->hasTag('messenger.transport_factory'), $factory);
        }

        self::assertSame('local_producta_failed', $builder->getDefinition(MoodleFailureTransportFactory::class)->getArgument(0));
    }
}
