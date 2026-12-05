<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Definition;

use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Session\HostSession;
use Middag\Framework\Http\Session\HostSessionStorage;
use Middag\Framework\Http\Session\SaveSessionListener;
use Middag\Moodle\Http\Session\MoodleSessionStorage;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Http\Session\Fixture\MoodleSessionGlobals;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;
use Symfony\Component\HttpFoundation\Session\Session;

/**
 * The product's container defines one `HostSession` over the product's
 * `MoodleSessionStorage`, with the Symfony `FlashBag` and bag keys of the
 * product. Nothing of it is built until the session is asked for, so a task or
 * a CLI command that never reads the session builds no storage.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class MoodleSessionDefinitionTest extends TestCase
{
    use MoodleSessionGlobals;

    protected function setUp(): void
    {
        $this->openMoodleSession();
    }

    protected function tearDown(): void
    {
        $this->restoreMoodleSession();
    }

    #[Test]
    public function theProductHasOneHostSessionOverItsMoodleStorage(): void
    {
        $container = FixtureComposition::compile('local_producta');

        self::assertFalse($container->initialized(HttpKernelFactory::SESSION_ID), 'nothing is built before the session is asked for');

        $session = $container->get(HttpKernelFactory::SESSION_ID);

        self::assertInstanceOf(HostSession::class, $session);
        self::assertSame($session, $container->get(HttpKernelFactory::SESSION_ID));

        $storage = (new ReflectionProperty(Session::class, 'storage'))->getValue($session);
        self::assertInstanceOf(MoodleSessionStorage::class, $storage);
        self::assertInstanceOf(FlashBag::class, $session->getFlashBag());

        $session->set('name', 'value');
        $session->getFlashBag()->add('success', 'saved');

        self::assertSame('value', $_SESSION['_middag_local_producta_attributes']['name']);
        self::assertSame(['success' => ['saved']], $_SESSION['_middag_local_producta_flashes']);
    }

    #[Test]
    public function theStorageIsTheHostContractAndNoSaveListenerIsRegistered(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class)->setArguments([[]]);
        (new MoodleBootstrap('local_producta', 'local_producta_failed'))->configure($builder);

        self::assertSame(MoodleSessionStorage::class, (string) $builder->getAlias(HostSessionStorage::class));
        self::assertSame(['local_producta'], $builder->getDefinition(MoodleSessionStorage::class)->getArguments());
        self::assertSame('_middag_local_producta_attributes', $builder->getParameter(HttpKernelFactory::ATTRIBUTES_KEY_PARAMETER));
        self::assertSame('_middag_local_producta_flashes', $builder->getParameter(HttpKernelFactory::FLASH_KEY_PARAMETER));
        self::assertSame(FlashBag::class, $builder->getDefinition(HttpKernelFactory::SESSION_FLASH_BAG_ID)->getClass());

        foreach ($builder->getDefinitions() as $definition) {
            self::assertNotSame(SaveSessionListener::class, $definition->getClass(), 'Moodle writes and closes the session; no save listener');
        }
    }

    #[Test]
    public function aKernelThatNeverReadsTheSessionBuildsNoStorage(): void
    {
        $container = FixtureComposition::compile('local_producta');

        // A task or a CLI command reads its own services, never the session.
        $container->get('event_dispatcher');

        self::assertFalse($container->initialized(HttpKernelFactory::SESSION_ID));
        self::assertFalse($container->initialized(MoodleSessionStorage::class));
    }
}
