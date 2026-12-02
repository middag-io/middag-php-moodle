<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Controller;

use ArrayObject;
use core\session\manager;
use Middag\Framework\Exception\MiddagAuthenticationException;
use Middag\Framework\Exception\MiddagAuthorizationException;
use Middag\Moodle\Domain\Context\Enum\ContextLevel;
use Middag\Moodle\Http\Controller\AbstractApiController;
use Middag\Moodle\Security\Contract\AuthenticationInterface;
use Middag\Moodle\Security\Contract\CapabilityInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use webservice;

/**
 * The real API pipeline, driven through the final preHandle(): the route is
 * configured, the request authenticated (web service token or session), then
 * the login and capability checks run, then CSRF, then the page setup.
 *
 * Each test runs in its own process: NO_MOODLE_COOKIES is a constant.
 *
 * @internal
 */
#[CoversClass(AbstractApiController::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApiPipelineTest extends TestCase
{
    /** @var ArrayObject<int, string> */
    private ArrayObject $log;

    protected function setUp(): void
    {
        $this->log = new ArrayObject();
        $GLOBALS['USER'] = (object) ['id' => 0];
    }

    #[Test]
    public function theStepsRunInOrderForASessionCaller(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 7];

        $controller = $this->controller($this->request(['HTTP_X_CSRF_TOKEN' => 'good']));
        $controller->preHandle();

        self::assertSame(['configure', 'authenticate', 'capabilities', 'csrf', 'complete'], $this->log->getArrayCopy());
    }

    #[Test]
    public function aPostWithoutTokenOrSessionIsUnauthenticated(): void
    {
        $controller = $this->controller($this->request());

        try {
            $controller->preHandle();
            self::fail('A POST without token or session passed.');
        } catch (MiddagAuthenticationException) {
            self::assertNotContains('complete', $this->log->getArrayCopy());
        }
    }

    #[Test]
    public function aCookielessTokenOfAnAcceptedServicePassesWithoutSesskey(): void
    {
        define('NO_MOODLE_COOKIES', true);

        webservice::$handler = static function (string $token): array {
            $owner = (object) ['id' => 42];
            manager::set_user($owner);

            return ['user' => $owner, 'token' => new stdClass(), 'service' => (object) ['shortname' => 'local_example_api']];
        };

        $controller = $this->controller($this->request(['HTTP_AUTHORIZATION' => 'Bearer tok']));
        // The route requires login, as #[Auth] would through the kernel.
        $controller->setRequireLogin();
        $controller->preHandle();

        self::assertSame(42, $GLOBALS['USER']->id);
        self::assertContains('complete', $this->log->getArrayCopy());
        self::assertNotContains('csrf', $this->log->getArrayCopy());
    }

    #[Test]
    public function aSessionCallerWithAnyBearerHeaderStillNeedsTheSesskey(): void
    {
        define('NO_MOODLE_COOKIES', true);
        $GLOBALS['USER'] = (object) ['id' => 7];

        webservice::$handler = static function (string $token): never {
            throw new RuntimeException('The token must not be authenticated for a session caller.');
        };

        $controller = $this->controller($this->request(['HTTP_AUTHORIZATION' => 'Bearer junk']));

        try {
            $controller->preHandle();
            self::fail('A session POST without sesskey passed because it carried a Bearer header.');
        } catch (MiddagAuthorizationException) {
            self::assertNotContains('complete', $this->log->getArrayCopy());
        }
    }

    /**
     * @param array<string, string> $server
     */
    private function request(array $server = []): Request
    {
        return new Request(server: ['REQUEST_METHOD' => 'POST'] + $server);
    }

    private function controller(Request $request): PipelineApiController
    {
        $log = $this->log;

        $auth = new readonly class($log) implements AuthenticationInterface {
            /** @param ArrayObject<int, string> $log */
            public function __construct(private ArrayObject $log) {}

            public function requireLogin(?int $courseid = null, bool $autologinguest = true, bool $preventRedirect = false): void {}

            public function isLoggedIn(): bool
            {
                return ($GLOBALS['USER']->id ?? 0) > 0;
            }

            public function isGuest(): bool
            {
                return false;
            }

            public function requireSesskey(): void {}

            public function confirmSesskey(string $token): bool
            {
                $this->log[] = 'csrf';

                return $token === 'good';
            }
        };

        $capability = new readonly class($log) implements CapabilityInterface {
            /** @param ArrayObject<int, string> $log */
            public function __construct(private ArrayObject $log) {}

            public function can(string $capability, ContextLevel $contextlevel = ContextLevel::System, int $instanceid = 0, ?int $userid = null): bool
            {
                return true;
            }

            public function authorize(string $capability, ContextLevel $contextlevel = ContextLevel::System, int $instanceid = 0, ?int $userid = null): void
            {
                $this->log[] = 'capabilities';
            }
        };

        $controller = new PipelineApiController($log);
        $controller->setRequest($request);
        $controller->setContainer(new readonly class([AuthenticationInterface::class => $auth, CapabilityInterface::class => $capability]) implements ContainerInterface {
            /** @param array<string, object> $services */
            public function __construct(private array $services) {}

            public function get(string $id): object
            {
                return $this->services[$id];
            }

            public function has(string $id): bool
            {
                return isset($this->services[$id]);
            }
        });

        return $controller;
    }
}

/**
 * An API controller that records each step of the pipeline it can observe.
 *
 * @internal
 */
final class PipelineApiController extends AbstractApiController
{
    /** @param ArrayObject<int, string> $log */
    public function __construct(private readonly ArrayObject $log) {}

    public function handle(): void
    {
        $this->log[] = 'complete';
        $this->handled = true;
    }

    protected function configureRoute(): void
    {
        $this->log[] = 'configure';
        $this->setRequireCapabilities(['cap/api']);
    }

    protected function authenticateApiRequest(): void
    {
        $this->log[] = 'authenticate';
        parent::authenticateApiRequest();
    }

    /** @return list<string> */
    protected function acceptedTokenServices(): array
    {
        return ['local_example_api'];
    }
}
