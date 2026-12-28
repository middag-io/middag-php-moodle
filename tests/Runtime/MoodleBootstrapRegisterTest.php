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

use Middag\Framework\Database\AfterCommitQueue;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Database\Contract\TransactionManagerInterface;
use Middag\Framework\Http\Client\DestinationGuardInterface;
use Middag\Framework\Http\Client\RequestIdHttpClient;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\Contract\ResponseEmitterInterface;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Inertia\InertiaConfiguration;
use Middag\Framework\Http\Security\Contract\HostLoginPolicyInterface;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Framework\Http\Validation\ValidationErrorBag;
use Middag\Framework\Kernel\Contract\ComponentNameResolverInterface;
use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Kernel\Contract\MaintenanceGateInterface;
use Middag\Framework\Kernel\Version\LibraryVersionGuard;
use Middag\Framework\Kernel\Version\LibraryVersionNoticeInterface;
use Middag\Framework\Logging\Contract\ActorResolverInterface;
use Middag\Framework\Shared\Contract\InputTimeZoneProviderInterface;
use Middag\Framework\Translation\Resolver\ViolationKeyMap;
use Middag\Moodle\Bus\MoodleUserContextMiddleware;
use Middag\Moodle\Config\MoodleConfigResolver;
use Middag\Moodle\Database\AfterCommit;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use Middag\Moodle\Database\TransactionManager;
use Middag\Moodle\Http\Client\MoodleDestinationGuard;
use Middag\Moodle\Http\Inertia\MoodleInertiaBootstrap;
use Middag\Moodle\Http\MoodleInputTimeZoneProvider;
use Middag\Moodle\Http\MoodleResponseEmitter;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Http\Security\MoodleLoginPolicy;
use Middag\Moodle\Http\Security\MoodleSesskeyVerifier;
use Middag\Moodle\Logging\MoodleActorResolver;
use Middag\Moodle\Logging\MoodleLogger;
use Middag\Moodle\Mail\MoodleMailTransport;
use Middag\Moodle\Output\Contract\ViewAdapterInterface;
use Middag\Moodle\Output\MoodleView;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Runtime\MoodleComponentNameResolver;
use Middag\Moodle\Runtime\MoodleHostContext;
use Middag\Moodle\Runtime\MoodleLibraryVersionNotice;
use Middag\Moodle\Runtime\MoodleMaintenanceGate;
use Middag\Moodle\Security\MoodleCapabilityChecker;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Translation\MoodleTranslator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use stdClass;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * `configure()` binds every framework port to its Moodle adapter, and the
 * result compiles with the framework passes, the violation key map included.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class MoodleBootstrapRegisterTest extends TestCase
{
    /** Port id to the Moodle class its definition builds. */
    private const array PORTS = [
        HostComponentContextInterface::class => MoodleHostContext::class,
        ComponentNameResolverInterface::class => MoodleComponentNameResolver::class,
        ConfigResolverInterface::class => MoodleConfigResolver::class,
        ConnectionAdapterInterface::class => MoodleConnectionAdapter::class,
        TransactionManagerInterface::class => TransactionManager::class,
        MaintenanceGateInterface::class => MoodleMaintenanceGate::class,
        ViewAdapterInterface::class => MoodleView::class,
        LoggerInterface::class => MoodleLogger::class,
        ResponseEmitterInterface::class => MoodleResponseEmitter::class,
        AuthenticatorInterface::class => MoodleAuthenticator::class,
        CapabilityCheckerInterface::class => MoodleCapabilityChecker::class,
        CsrfTokenVerifierInterface::class => MoodleSesskeyVerifier::class,
        HostLoginPolicyInterface::class => MoodleLoginPolicy::class,
        LibraryVersionNoticeInterface::class => MoodleLibraryVersionNotice::class,
        DestinationGuardInterface::class => MoodleDestinationGuard::class,
        HttpClientInterface::class => RequestIdHttpClient::class,
    ];

    #[Test]
    public function bindsEveryPort(): void
    {
        $builder = new ContainerBuilder();
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        foreach (self::PORTS as $port => $concrete) {
            self::assertTrue($builder->has($port), $port . ' is not bound.');
            self::assertSame($concrete, $builder->findDefinition($port)->getClass(), $port);
        }

        $inertia = $builder->findDefinition(InertiaConfiguration::class);
        self::assertSame([MoodleInertiaBootstrap::class, 'configuration'], $inertia->getFactory());
        self::assertSame('local_example', $inertia->getArgument(1));
    }

    #[Test]
    public function bindsTheGuardMailTransportTranslatorAndViolationKeyMap(): void
    {
        $builder = new ContainerBuilder();
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        self::assertSame(MoodleDestinationGuard::class, $builder->findDefinition(DestinationGuardInterface::class)->getClass());
        self::assertSame(RequestIdHttpClient::class, $builder->findDefinition(HttpClientInterface::class)->getClass());
        self::assertSame(MoodleMailTransport::class, $builder->findDefinition(TransportInterface::class)->getClass());
        self::assertSame(MoodleTranslator::class, $builder->findDefinition(TranslatorInterface::class)->getClass());
        self::assertSame(LibraryVersionGuard::class, $builder->findDefinition(LibraryVersionGuard::class)->getClass());
        self::assertTrue($builder->has('messenger.middleware.' . MoodleUserContextMiddleware::ID));

        $keyMap = $builder->getDefinition(ViolationKeyMap::class);
        self::assertSame(ViolationKeyMap::class, $keyMap->getClass());
        self::assertFalse($keyMap->isPublic(), 'the key map is private');
        self::assertFalse($builder->hasAlias(ViolationKeyMap::class), 'a definition, swappable by id');
    }

    #[Test]
    public function bindsMoodleInputTimeZoneProviderUnlessThePluginBoundIt(): void
    {
        $builder = new ContainerBuilder();
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);
        self::assertSame(MoodleInputTimeZoneProvider::class, $builder->findDefinition(InputTimeZoneProviderInterface::class)->getClass());

        $builder = new ContainerBuilder();
        $builder->register(InputTimeZoneProviderInterface::class, stdClass::class);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);
        self::assertSame(stdClass::class, $builder->findDefinition(InputTimeZoneProviderInterface::class)->getClass());
    }

    #[Test]
    public function bindsMoodleActorResolverUnlessThePluginBoundIt(): void
    {
        $builder = new ContainerBuilder();
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);
        self::assertSame(MoodleActorResolver::class, $builder->findDefinition(ActorResolverInterface::class)->getClass());

        $builder = new ContainerBuilder();
        $builder->register(ActorResolverInterface::class, stdClass::class);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);
        self::assertSame(stdClass::class, $builder->findDefinition(ActorResolverInterface::class)->getClass());
    }

    #[Test]
    public function bindsTheQueueOfTheTransactionSoTheCacheStaysOutOfIt(): void
    {
        $builder = new ContainerBuilder();
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        self::assertSame([AfterCommit::class, 'queue'], $builder->getDefinition(AfterCommitQueue::class)->getFactory());
    }

    #[Test]
    public function aPluginSwapsTheViolationKeyMapById(): void
    {
        $GLOBALS['__middag_test_component_dir'] = __DIR__;

        try {
            $container = FixtureComposition::compile('local_example', static function (ContainerBuilder $builder): void {
                $builder->register(ViolationKeyMap::class, ViolationKeyMap::class)->setArguments([[NotBlank::IS_BLANK_ERROR => 'custom.blank']]);
                // Expose the framework's error bag, a consumer of the key map, to read it back.
                $builder->addCompilerPass(new class implements CompilerPassInterface {
                    public function process(ContainerBuilder $container): void
                    {
                        $container->getDefinition(ValidationErrorBag::class)->setPublic(true);
                    }
                });
            });
        } finally {
            unset($GLOBALS['__middag_test_component_dir']);
        }

        self::assertTrue($container->isCompiled());

        $bag = $container->get(ValidationErrorBag::class);
        self::assertInstanceOf(ValidationErrorBag::class, $bag);
        $violation = new ConstraintViolation('blank', 'blank', [], null, 'name', '', null, NotBlank::IS_BLANK_ERROR, new NotBlank());

        self::assertSame('validation.custom.blank', $bag->messageFor($violation)->key, 'the swapped map decides the key');
    }

    #[Test]
    public function compilesWithTheFrameworkPasses(): void
    {
        $GLOBALS['__middag_test_component_dir'] = __DIR__;

        try {
            $container = FixtureComposition::compile('local_example');
        } finally {
            unset($GLOBALS['__middag_test_component_dir']);
        }

        self::assertTrue($container->isCompiled());
        // The framework passes ran: the HTTP kernel entry is a public host entry.
        self::assertTrue($container->has(HttpKernelFactory::KERNEL_ID));
        self::assertInstanceOf(HttpKernelInterface::class, $container->get(HttpKernelFactory::KERNEL_ID));
    }
}
