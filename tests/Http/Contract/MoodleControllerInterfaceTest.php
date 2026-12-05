<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Contract;

use Middag\Moodle\Http\Contract\MoodleControllerInterface;
use Middag\Moodle\Http\Controller\AbstractApiController;
use Middag\Moodle\Http\Controller\AbstractController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The controller contract and the bases carry no login, capability or CSRF
 * flag: the gate decides from `#[Auth]`, `#[Csrf]` and `#[Sesskey]`.
 *
 * @internal
 */
#[CoversClass(AbstractController::class)]
#[CoversClass(AbstractApiController::class)]
final class MoodleControllerInterfaceTest extends TestCase
{
    private const array FLAGS = [
        'setRequireLogin', 'setRequireSesskey', 'setRequireCapabilities', 'setRequireCapabilityRequirements',
        'requireLogin', 'verifyCsrf', 'checkCapabilities', 'csrfProtectsCurrentCaller', 'csrfTokenFromRequest',
        'authenticateRoute', 'authentication', 'disableAuthentication', 'requiresAuthentication',
    ];

    private const array PROPERTIES = ['requireLogin', 'requireSesskey', 'requiredLogin', 'capabilities', 'capabilityRequirements', 'capabilityContextLevel'];

    #[Test]
    public function theControllerContractHasNoAccessFlags(): void
    {
        self::assertSame(['preHandle'], array_values(array_map(
            static fn (ReflectionMethod $method): string => $method->getName(),
            array_filter((new ReflectionClass(MoodleControllerInterface::class))->getMethods(), static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === MoodleControllerInterface::class),
        )));

        foreach ([AbstractController::class, AbstractApiController::class] as $base) {
            $class = new ReflectionClass($base);

            foreach (self::FLAGS as $method) {
                self::assertFalse($class->hasMethod($method), $base . '::' . $method . '()');
            }

            foreach (self::PROPERTIES as $property) {
                self::assertFalse($class->hasProperty($property), $base . '::$' . $property);
            }

            self::assertFalse($class->hasConstant('IDEMPOTENT_METHODS'), $base);
        }
    }
}
