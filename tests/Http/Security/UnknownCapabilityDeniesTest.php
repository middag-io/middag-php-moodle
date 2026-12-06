<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security;

use Middag\Framework\Http\Auth\CapabilityRequirement;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Http\Security\AccessGate;
use Middag\Framework\Http\Security\Conformance\UnknownCapabilityDeniesConformanceTestCase;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Security\MoodleCapabilityChecker;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The framework's unknown-capability kit on the Moodle strategies: a
 * capability the site does not map, a checker that throws and a scope the
 * checker refuses are all a 403, never a grant and never a 500.
 *
 * @internal
 */
#[CoversClass(MoodleCapabilityChecker::class)]
#[CoversClass(MoodleAuthenticator::class)]
final class UnknownCapabilityDeniesTest extends UnknownCapabilityDeniesConformanceTestCase
{
    /** @var array<string, mixed> */
    private array $saved = [];

    private RequestStack $stack;

    protected function setUp(): void
    {
        foreach (['USER', 'SESSION', 'CFG'] as $name) {
            $this->saved[$name] = $GLOBALS[$name] ?? null;
        }

        $GLOBALS['SESSION'] = new stdClass();
        $GLOBALS['CFG'] = (object) ['wwwroot' => 'https://moodle.example'];
        $this->stack = new RequestStack();
        $this->stack->push(Request::create('/'));
    }

    protected function tearDown(): void
    {
        foreach (['__middag_test_has_capability', '__middag_test_capabilities_asked', '__middag_test_require_login_refuses', '__middag_test_isguest'] as $switch) {
            unset($GLOBALS[$switch]);
        }

        foreach ($this->saved as $name => $value) {
            $GLOBALS[$name] = $value;
        }
    }

    protected function createGate(?AuthenticatorInterface $authenticator = null, ?CapabilityCheckerInterface $capabilities = null): AccessGate
    {
        return new AccessGate($authenticator, $capabilities, AccessDefault::RequireLogin);
    }

    protected function authenticator(): AuthenticatorInterface
    {
        return new MoodleAuthenticator($this->stack);
    }

    protected function capabilityChecker(): CapabilityCheckerInterface
    {
        return new MoodleCapabilityChecker(new MoodleCapabilityMap(['known.capability' => 'local/shop:known']));
    }

    protected function actAsAnonymous(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 0];
        $GLOBALS['__middag_test_require_login_refuses'] = true;
    }

    protected function actAsUser(int|string $id, array $grantedKeys = []): void
    {
        $GLOBALS['USER'] = (object) ['id' => (int) $id, 'auth' => 'manual'];
        $GLOBALS['__middag_test_has_capability'] = $grantedKeys !== [];
    }

    protected function requirement(string $key): CapabilityRequirement
    {
        return CapabilityRequirement::from($key);
    }

    protected function request(string $method): Request
    {
        return $this->stack->getMainRequest() ?? Request::create('/', $method);
    }
}
