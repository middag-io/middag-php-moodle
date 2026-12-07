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
use LogicException;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Http\Security\AccessGate;
use Middag\Framework\Http\Security\Contract\HostLoginPolicyInterface;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Http\Security\MoodleLoginPolicy;
use Middag\Moodle\Http\Security\MoodleSesskeyVerifier;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityChecker;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessPageController;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * `MoodleBootstrap::configure()` binds the access ports, with no way to skip
 * them, and the framework's gate receives them by constructor.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
#[RunTestsInSeparateProcesses]
final class MoodleBootstrapAccessWiringTest extends KernelTestCase
{
    #[Test]
    public function configureBindsAuthenticatorCheckerVerifierAndRequireLogin(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class);
        (new MoodleBootstrap('local_plugina', 'local_plugina_failed'))->configure($builder);

        self::assertSame(MoodleAuthenticator::class, $builder->findDefinition(AuthenticatorInterface::class)->getClass());
        self::assertSame(MoodleCapabilityChecker::class, $builder->findDefinition(CapabilityCheckerInterface::class)->getClass());
        self::assertSame(MoodleSesskeyVerifier::class, $builder->findDefinition(CsrfTokenVerifierInterface::class)->getClass());
        self::assertSame(MoodleLoginPolicy::class, $builder->findDefinition(HostLoginPolicyInterface::class)->getClass());
        self::assertSame(AccessDefault::RequireLogin, $this->gateProperty($this->compileWithAuthRoute(), 'default'));
        self::assertSame([], $builder->findDefinition(MoodleAuthenticator::class)->getArgument('$acceptedTokenServices'));

        // The bootstrap has no option that leaves a port out: its options are the
        // flash bag class and the facade base the compile checks slots against.
        self::assertSame(['component', 'failureTable', 'flashBag', 'facadeBase'], array_map(
            static fn (ReflectionParameter $parameter): string => $parameter->getName(),
            (new ReflectionMethod(MoodleBootstrap::class, '__construct'))->getParameters(),
        ));

        // The checker reads the plugin's capability map; a build without it fails (MoodleCapabilityMapWiringTest).
        $fresh = new ContainerBuilder();
        (new MoodleBootstrap('local_plugina', 'local_plugina_failed'))->configure($fresh);
        self::assertSame(MoodleCapabilityMap::class, (string) $fresh->findDefinition(CapabilityCheckerInterface::class)->getArgument(0));
    }

    #[Test]
    public function theBootstrapAnswersPlatformAndProjectRoot(): void
    {
        $GLOBALS['__middag_test_component_dir'] = '/var/www/moodle/local/plugina';

        try {
            $bootstrap = new MoodleBootstrap('local_plugina', 'local_plugina_failed');

            self::assertSame('moodle', $bootstrap->platform());
            self::assertSame('/var/www/moodle/local/plugina', $bootstrap->getProjectRoot());
        } finally {
            unset($GLOBALS['__middag_test_component_dir']);
        }
    }

    #[Test]
    public function thePortsAreInjectedNotLookedUp(): void
    {
        $builder = $this->compileWithAuthRoute();

        // The gate holds the Moodle ports themselves, handed by its constructor.
        self::assertInstanceOf(MoodleAuthenticator::class, $this->gateProperty($builder, 'authenticator'));
        self::assertInstanceOf(MoodleCapabilityChecker::class, $this->gateProperty($builder, 'capabilities'));
        self::assertInstanceOf(MoodleSesskeyVerifier::class, $this->gateProperty($builder, 'csrf'));

        // The ports are private: nothing outside the container can look them up.
        // The login policy is a host entry, read by Kernel::decideForAction() as the gate is.
        foreach ([AuthenticatorInterface::class, CapabilityCheckerInterface::class, CsrfTokenVerifierInterface::class, MoodleAuthenticator::class] as $id) {
            self::assertFalse($builder->has($id) && $builder->findDefinition($id)->isPublic(), $id);
        }
    }

    #[Test]
    public function anAuthRouteBootsBecauseTheAuthenticatorIsAlwaysBound(): void
    {
        self::assertTrue($this->compileWithAuthRoute()->isCompiled());
    }

    #[Test]
    public function aCompositionWithoutTheAuthenticatorFailsTheBoot(): void
    {
        try {
            $this->compileWithAuthRoute(static function (ContainerBuilder $builder): void {
                $builder->removeAlias(AuthenticatorInterface::class);
            });
            self::fail('A composition without the authenticator booted.');
        } catch (LogicException $logicException) {
            self::assertStringContainsString(AccessPageController::class . '::secured()', $logicException->getMessage());
            self::assertStringContainsString(AuthenticatorInterface::class, $logicException->getMessage());
        }
    }

    private function gateProperty(ContainerBuilder $builder, string $property): mixed
    {
        return (new ReflectionProperty(AccessGate::class, $property))->getValue($builder->get(HttpKernelFactory::ACCESS_GATE_ID));
    }

    private function compileWithAuthRoute(?Closure $change = null): ContainerBuilder
    {
        return FixtureComposition::compile('local_plugina', static function (ContainerBuilder $builder) use ($change): void {
            $builder->register(AccessPageController::class, AccessPageController::class)->setAutowired(true)->setAutoconfigured(true)->addTag('controller.service_arguments');

            if ($change instanceof Closure) {
                $change($builder);
            }
        });
    }
}
