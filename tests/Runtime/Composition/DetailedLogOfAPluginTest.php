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

use FilesystemIterator;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Framework\Logging\Contract\SecretRedactorInterface;
use Middag\Framework\Logging\LoggerFactory;
use Middag\Framework\Logging\Redactor\DefaultSecretRedactor;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The recipe of `UPGRADING.md` for the detailed log of one part.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class DetailedLogOfAPluginTest extends TestCase
{
    private mixed $user = null;

    private mixed $database = null;

    private string $logs = '';

    protected function setUp(): void
    {
        $this->user = $GLOBALS['USER'] ?? null;
        $this->database = $GLOBALS['DB'] ?? null;
        $GLOBALS['USER'] = (object) ['id' => 42, 'timezone' => 'America/Sao_Paulo'];
        $GLOBALS['DB'] = $this->createStub(moodle_database::class);
        $this->logs = sys_get_temp_dir() . '/middag-detailed-log-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        $GLOBALS['USER'] = $this->user;
        $GLOBALS['DB'] = $this->database;
        (new Filesystem())->remove($this->logs);
    }

    #[Test]
    public function aPluginWithNoFactoryOfItsOwnIsToldThatNobodyWrites(): void
    {
        self::assertStringContainsString('No line will be written', $this->turnOn($this->container(null)));
    }

    #[Test]
    #[TestWith([true])]
    #[TestWith([false])]
    public function theFactoryOfThePluginWritesTheDetailsOnlyWhileTheyAreOnAndHidesItsNames(bool $before): void
    {
        $container = $this->container($before);
        $channels = $container->get(LoggerFactory::class);
        self::assertInstanceOf(LoggerFactory::class, $channels);

        $channels->forChannel('orders', 'sync')->debug('before');
        self::assertStringNotContainsString('No line will be written', $this->turnOn($container));
        $channels->forChannel('orders', 'sync')->debug('during', ['member_card' => '555-1234']);
        $channels->forChannel('invoices', 'sync')->debug('of another part');

        $written = '';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->logs, FilesystemIterator::SKIP_DOTS)) as $file) {
            $written .= (string) file_get_contents((string) $file);
        }

        self::assertStringContainsString('during', $written);
        self::assertStringNotContainsString('before', $written);
        self::assertStringNotContainsString('of another part', $written);
        self::assertStringNotContainsString('555-1234', $written);
    }

    /**
     * @param null|bool $before whether the plugin registers its factory before the two calls or after them, or null for none
     */
    private function container(?bool $before): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'prod');
        $builder->register(RouterInterface::class)->setSynthetic(true);
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
        $builder->register('cache.app', ArrayAdapter::class);

        if ($before === true) {
            $this->factoryOfThePlugin($builder);
        }

        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);
        FrameworkDefaults::register($builder);

        if ($before === false) {
            $this->factoryOfThePlugin($builder);
        }

        KernelPasses::register($builder);
        $builder->compile();

        return $builder;
    }

    private function factoryOfThePlugin(ContainerBuilder $builder): void
    {
        $builder->register(LoggerFactory::class, LoggerFactory::class)
            ->setAutowired(true)
            ->setArgument('$basePath', $this->logs)
            ->setPublic(true);
        $builder->register(SecretRedactorInterface::class, DefaultSecretRedactor::class)
            ->setArguments([['member_card']]);
    }

    private function turnOn(ContainerBuilder $container): string
    {
        $command = $container->get('middag.command.log_debug');
        self::assertInstanceOf(Command::class, $command);
        $tester = new CommandTester($command);
        self::assertSame(Command::SUCCESS, $tester->execute(['part' => 'orders', '--minutes' => '30']), $tester->getDisplay());

        return $tester->getDisplay();
    }
}
