<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Conformance;

use Middag\Framework\Http\Auth\CapabilityRequirement;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\EventListener\RouteAccessListener;
use Middag\Framework\Http\Security\AbstractCsrfTokenVerifier;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Http\Security\AccessGate;
use Middag\Framework\Http\Security\AccessRequirementReader;
use Middag\Framework\Http\Security\Conformance\AccessConformanceTestCase;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Http\Security\MoodleLoginPolicy;
use Middag\Moodle\Http\Security\MoodleSesskeyVerifier;
use Middag\Moodle\Security\MoodleCapabilityChecker;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ControllerResolver;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The framework's access kit on the Moodle ports (MDL-024 rule 27): the
 * Moodle authenticator, capability checker and sesskey verifier inside the
 * framework's gate, driven through a kernel that carries the Moodle login
 * policy on the framework's route listener, as the plugin's kernel does.
 *
 * @internal
 */
#[CoversClass(MoodleAuthenticator::class)]
#[CoversClass(MoodleCapabilityChecker::class)]
#[CoversClass(MoodleSesskeyVerifier::class)]
final class MoodleAccessConformanceTest extends AccessConformanceTestCase
{
    /** The kit's capability keys, each mapped to its own Moodle capability. */
    private const array MAP = [
        'known.capability' => 'local/shop:known',
        'another.capability' => 'local/shop:another',
        'first.capability' => 'local/shop:first',
        'second.capability' => 'local/shop:second',
    ];

    /** @var array<string, mixed> */
    private array $saved = [];

    private RequestStack $stack;

    protected function setUp(): void
    {
        require_once __DIR__ . '/../stubs/support/session-id.php';

        foreach (['USER', 'SESSION', 'CFG'] as $name) {
            $this->saved[$name] = $GLOBALS[$name] ?? null;
        }

        $GLOBALS['SESSION'] = new stdClass();
        $GLOBALS['CFG'] = (object) ['wwwroot' => 'https://moodle.example'];
        $GLOBALS['__middag_test_sesskey'] = 'sesskey000';
        $this->stack = new RequestStack();
        $this->request('GET');
    }

    protected function tearDown(): void
    {
        foreach (['__middag_test_has_capability', '__middag_test_capabilities_asked', '__middag_test_require_login_refuses', '__middag_test_isguest', '__middag_test_sesskey', '__middag_test_sessions', '__middag_test_php_session_id'] as $switch) {
            unset($GLOBALS[$switch]);
        }

        foreach ($this->saved as $name => $value) {
            $GLOBALS[$name] = $value;
        }
    }

    protected function createGate(?AuthenticatorInterface $authenticator = null, ?CapabilityCheckerInterface $capabilities = null): AccessGate
    {
        $default = $authenticator instanceof AuthenticatorInterface ? AccessDefault::RequireLogin : AccessDefault::Public;
        $verifier = $authenticator instanceof MoodleAuthenticator ? new MoodleSesskeyVerifier($authenticator) : null;

        return new AccessGate($authenticator, $capabilities, $default, null, $verifier, true);
    }

    protected function authenticator(): AuthenticatorInterface
    {
        return new MoodleAuthenticator($this->stack);
    }

    protected function capabilityChecker(): CapabilityCheckerInterface
    {
        return new MoodleCapabilityChecker(new MoodleCapabilityMap(self::MAP));
    }

    protected function actAsAnonymous(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 0];
        $GLOBALS['__middag_test_require_login_refuses'] = true;
    }

    protected function actAsGuest(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 1, 'auth' => 'manual'];
        $GLOBALS['__middag_test_isguest'] = true;
    }

    protected function actAsUser(int|string $id, array $grantedKeys = []): void
    {
        if (!\is_int($id) && !ctype_digit($id)) {
            // Moodle's user id is the integer key of mdl_user: a UUID caller does not exist.
            self::markTestSkipped('A Moodle user id is an integer; the UUID case of the kit does not apply.');
        }

        $GLOBALS['USER'] = (object) ['id' => (int) $id, 'auth' => 'manual'];
        $GLOBALS['__middag_test_has_capability'] = array_values(array_map(static fn (string $key): string => self::MAP[$key] ?? $key, $grantedKeys));
        unset($GLOBALS['__middag_test_require_login_refuses'], $GLOBALS['__middag_test_isguest']);
    }

    protected function openSession(int|string $id): string
    {
        $session = 'session' . \count($GLOBALS['__middag_test_sessions'] ?? []);
        $GLOBALS['__middag_test_sessions'][$session] = (int) $id;

        return $session;
    }

    protected function actWithSession(string $session): void
    {
        $this->request('GET');
        $GLOBALS['__middag_test_php_session_id'] = $session;
        $owner = $GLOBALS['__middag_test_sessions'][$session] ?? null;

        // A request whose session record is gone starts with nobody logged in.
        if ($owner === null) {
            $this->actAsAnonymous();

            return;
        }

        $this->actAsUser($owner);
    }

    protected function requirement(string $key): CapabilityRequirement
    {
        return CapabilityRequirement::from($key);
    }

    protected function request(string $method): Request
    {
        while ($this->stack->pop() instanceof Request) {
            // One main request per decision.
        }

        $request = Request::create('https://moodle.example/local/shop/index.php/x', $method);
        $this->stack->push($request);

        return $request;
    }

    protected function hostCsrfVerifier(): ?AbstractCsrfTokenVerifier
    {
        $authenticator = $this->authenticator();

        return $authenticator instanceof MoodleAuthenticator ? new MoodleSesskeyVerifier($authenticator) : null;
    }

    protected function createKernel(AccessGate $gate, callable $middleware, ValueResolverInterface $resolver): HttpKernelInterface
    {
        $authenticator = $this->authenticator();
        $policy = $authenticator instanceof MoodleAuthenticator ? new MoodleLoginPolicy($authenticator) : null;

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(KernelEvents::CONTROLLER, new RouteAccessListener($gate, new AccessRequirementReader(), $authenticator, 'Session', null, $policy), 128);
        $dispatcher->addListener(KernelEvents::CONTROLLER, $middleware, 64);

        return new HttpKernel($dispatcher, new ControllerResolver(), $this->stack, new ArgumentResolver(null, [$resolver]));
    }
}
