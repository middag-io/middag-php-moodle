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

use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\Moodle\Config\MoodleConfigResolver;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * A service of the plugin that injects `ConfigResolverInterface` boots: the
 * bootstrap binds `MoodleConfigResolver` with the plugin's component, which
 * its constructor requires, and the resolver reads the plugin's settings.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class ConfigResolverBootTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_config']);
    }

    #[Test]
    public function aServiceThatInjectsTheConfigResolverBootsWithThePluginsComponent(): void
    {
        $GLOBALS['__middag_test_config'] = ['webhook_url' => 'https://hooks.example.test/in'];

        $container = FixtureComposition::compile('local_plugina', static function (ContainerBuilder $builder): void {
            $builder->register(ConfigConsumer::class, ConfigConsumer::class)
                ->setArguments([new Reference(ConfigResolverInterface::class)])
                ->setPublic(true);
        });

        $consumer = $container->get(ConfigConsumer::class);
        self::assertInstanceOf(ConfigConsumer::class, $consumer);
        self::assertInstanceOf(MoodleConfigResolver::class, $consumer->config);
        self::assertSame('local_plugina', (new ReflectionProperty(MoodleConfigResolver::class, 'component'))->getValue($consumer->config));
        self::assertSame('https://hooks.example.test/in', $consumer->config->get('webhook_url'));
        self::assertSame('fallback', $consumer->config->get('absent', null, 'fallback'));
    }
}

/**
 * A plugin service that reads its settings through the port.
 *
 * @internal
 */
final readonly class ConfigConsumer
{
    public function __construct(public ConfigResolverInterface $config) {}
}
