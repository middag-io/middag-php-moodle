<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security;

use core\session\manager;
use Middag\Framework\Http\Contract\ExceptionRendererInterface;
use Middag\Framework\Http\DefaultExceptionRenderer;
use Middag\Moodle\Http\MoodleExceptionRenderer;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Http\Security\MoodleSesskeyVerifier;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessLog;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use webservice;

/**
 * The framework's gate with the Moodle ports, through the kernel's plugin
 * entry: login, then capability, then CSRF, before middleware, arguments and
 * the action.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
#[CoversClass(MoodleAuthenticator::class)]
#[CoversClass(MoodleSesskeyVerifier::class)]
#[RunTestsInSeparateProcesses]
final class AccessThroughKernelTest extends AccessTestCase
{
    #[Test]
    public function anUndeclaredRouteRequiresLoginOnPageAndApi(): void
    {
        $GLOBALS['__middag_test_require_login_refuses'] = true;

        $page = $this->serve('/page/undeclared');
        self::assertSame(303, $page->getStatusCode());
        self::assertSame('https://moodle.test/login/index.php', $page->headers->get('Location'));

        $api = $this->serve('/api/undeclared');
        self::assertSame(401, $api->getStatusCode());
        self::assertNotContains('action', AccessLog::$events);

        unset($GLOBALS['__middag_test_require_login_refuses']);
        self::assertSame('undeclared', $this->serve('/page/undeclared')->getContent());
    }

    #[Test]
    public function aRefusedRequestSkipsMiddlewareArgumentsAndAction(): void
    {
        $GLOBALS['__middag_test_require_login_refuses'] = true;
        $this->serve('/page/secured');
        self::assertSame([], AccessLog::$events, 'login refusal');

        unset($GLOBALS['__middag_test_require_login_refuses']);
        $GLOBALS['__middag_test_has_capability'] = false;
        self::assertSame(403, $this->serve('/page/manage')->getStatusCode());
        self::assertSame([], AccessLog::$events, 'capability refusal');

        $GLOBALS['__middag_test_has_capability'] = true;
        self::assertSame(403, $this->serve('/page/secured', 'POST')->getStatusCode());
        self::assertSame([], AccessLog::$events, 'CSRF refusal');

        $this->serve('/page/secured', 'POST', post: ['sesskey' => self::SESSKEY]);
        self::assertSame(['middleware', 'arguments', 'action'], AccessLog::$events);
    }

    #[Test]
    public function loginThenCapabilityThenCsrfThroughTheKernel(): void
    {
        // Every check fails: login answers first.
        $GLOBALS['__middag_test_require_login_refuses'] = true;
        $GLOBALS['__middag_test_has_capability'] = false;
        self::assertSame(401, $this->serve('/api/orders', 'POST')->getStatusCode());
        self::assertArrayNotHasKey('__middag_test_capabilities_asked', $GLOBALS);

        // Logged in: the capability answers before CSRF.
        unset($GLOBALS['__middag_test_require_login_refuses']);
        $response = $this->serve('/api/orders', 'POST');
        self::assertSame(403, $response->getStatusCode());
        self::assertNotSame('csrf_token_mismatch', self::json($response)['error'] ?? null);

        // Granted: CSRF answers last.
        $GLOBALS['__middag_test_has_capability'] = true;
        $response = $this->serve('/api/orders', 'POST');
        self::assertSame(403, $response->getStatusCode());
        self::assertSame('csrf_token_mismatch', self::json($response)['error'] ?? null);

        self::assertSame(200, $this->serve('/api/orders', 'POST', ['X-CSRF-Token' => self::SESSKEY])->getStatusCode());
    }

    #[Test]
    public function aStatelessRequestStillGetsTheCapabilityCheck(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $this->install(['shop_api']);
        $this->moodleAccepts('shop_api');
        $GLOBALS['__middag_test_has_capability'] = false;

        $response = $this->serve('/api/orders', 'POST', ['Authorization' => 'Bearer tok']);

        self::assertSame(403, $response->getStatusCode());
        self::assertNotSame('csrf_token_mismatch', self::json($response)['error'] ?? null);
        self::assertNotContains('action', AccessLog::$events);
    }

    #[Test]
    public function aStatelessPostWithTheCapabilityNeedsNoSesskey(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $this->install(['shop_api']);
        $this->moodleAccepts('shop_api');

        // One entry per process: the plugin entry serves one main request.
        $response = $this->serve('/api/orders', 'POST', ['Authorization' => 'Bearer tok']);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(42, self::json($response)['user']);
    }

    /**
     * @param array<string, string> $headers
     */
    #[Test]
    #[DataProvider('clients')]
    public function theRefusalOfATokenInTheAddressNamesTheHeaderAndNeverTheToken(string $path, array $headers, bool $ownRenderer = false): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $this->install(['shop_api'], static function (ContainerBuilder $builder) use ($ownRenderer): void {
            if ($ownRenderer) {
                $builder->register(ExceptionRendererInterface::class, MoodleExceptionRenderer::class)
                    ->setArguments([new Definition(DefaultExceptionRenderer::class)]);
            }

            $builder->register('test.log', TestHandler::class)->setPublic(true);
            $builder->register(LoggerInterface::class, Logger::class)->setArguments(['test', [new Reference('test.log')]]);
        });
        $this->moodleAccepts('shop_api');

        $response = $this->serve($path, headers: $headers, query: ['wstoken' => 'k111']);

        self::assertSame(401, $response->getStatusCode());
        self::assertFalse($response->headers->has('Location'));
        self::assertStringContainsString('X-Middag-Token', (string) $response->getContent());
        self::assertStringNotContainsString('k111', $response->headers . $response->getContent());
        self::assertNotContains('action', AccessLog::$events);
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS);
        $log = PluginAKernel::container()->get('test.log');
        self::assertInstanceOf(TestHandler::class, $log);
        self::assertNotSame([], $log->getRecords());

        foreach ($log->getRecords() as $record) {
            self::assertStringNotContainsString('k111', print_r($record->toArray(), true));
        }

        self::assertStringNotContainsString('k111', (string) json_encode($GLOBALS['SESSION']));
    }

    /**
     * @return iterable<string, array{0: string, 1: array<string, string>, 2?: bool}>
     */
    public static function clients(): iterable
    {
        yield 'a system that asks for JSON' => ['/api/orders', ['Accept' => 'application/json']];

        yield 'a system that asks for nothing' => ['/api/orders', []];

        yield 'one that sends the header too' => ['/api/orders', ['X-Middag-Token' => 'k111']];

        yield 'a page, asked for as a browser does' => ['/page/secured', ['Accept' => 'text/html']];

        yield 'with the renderer of Moodle' => ['/api/orders', [], true];
    }

    #[Test]
    public function aPublicPageKeepsItsFormatWithATokenInTheAddress(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $this->install(['shop_api']);

        $response = $this->serve('/page/open-asks-who', headers: ['Accept' => 'text/html'], query: ['wstoken' => 'k111']);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringEndsWith(' out', (string) $response->getContent());
        self::assertStringStartsWith('text/html', (string) $response->headers->get('Content-Type'));
    }

    #[Test]
    public function aTokenOnAPublicRouteIsNotStateless(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $this->install(['shop_api']);
        $this->moodleAccepts('shop_api');

        // The public route never runs check(): the token is not a credential
        // and the POST needs the sesskey of a session, which this entry has not.
        $response = $this->serve('/api/hook', 'POST', ['Authorization' => 'Bearer tok']);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('csrf_token_mismatch', self::json($response)['error'] ?? null);
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS);
        self::assertSame(7, $GLOBALS['USER']->id);
    }

    #[Test]
    public function aRefusedSesskeyIs403CsrfTokenMismatch(): void
    {
        $json = $this->serve('/api/undeclared', 'POST', ['Accept' => 'application/json']);
        self::assertSame(403, $json->getStatusCode());
        self::assertSame('csrf_token_mismatch', self::json($json)['error'] ?? null);

        $inertia = $this->serve('/page/secured', 'POST', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml']);
        self::assertSame(403, $inertia->getStatusCode());
        self::assertStringContainsString('CSRF token mismatch', (string) $inertia->getContent());

        $browser = $this->serve('/page/secured', 'POST', ['Accept' => 'text/html']);
        self::assertSame(403, $browser->getStatusCode());
        self::assertNotContains('action', AccessLog::$events);
    }

    #[Test]
    public function aRefusedPageRequestKeepsTheInvalidsesskeyText(): void
    {
        // The plugin's renderer: Moodle's error page over the framework's.
        $this->install(extra: static function (ContainerBuilder $builder): void {
            $builder->register(ExceptionRendererInterface::class, MoodleExceptionRenderer::class)
                ->setArguments([new Definition(DefaultExceptionRenderer::class)]);
        });
        $GLOBALS['OUTPUT'] = new class {
            public function fatal_error(string $message, string $moreinfourl, string $link, mixed $backtrace, mixed $debuginfo, string $errorcode): string
            {
                return 'Moodle error page: ' . $errorcode;
            }
        };

        $response = $this->serve('/page/secured', 'POST', ['Accept' => 'text/html']);

        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('invalidsesskey', (string) $response->getContent());
    }

    #[Test]
    public function aRedirectingMutationIsCheckedBeforeTheAction(): void
    {
        $response = $this->serve('/page/mutate', 'POST', ['X-Inertia' => 'true']);

        self::assertSame(403, $response->getStatusCode());
        self::assertNotContains('mutated', AccessLog::$events);

        $response = $this->serve('/page/mutate', 'POST', ['X-Inertia' => 'true', 'X-XSRF-TOKEN' => self::SESSKEY]);
        self::assertSame(303, $response->getStatusCode());
        self::assertContains('mutated', AccessLog::$events);
    }

    #[Test]
    public function aPublicRoutePostNeedsTheSesskeyUnlessOptedOut(): void
    {
        $GLOBALS['__middag_test_require_login_refuses'] = true;
        $GLOBALS['USER'] = (object) ['id' => 0];

        self::assertSame(403, $this->serve('/page/open', 'POST')->getStatusCode());
        self::assertSame(403, $this->serve('/api/hook', 'POST')->getStatusCode());
        self::assertNotContains('action', AccessLog::$events);

        // A visitor posts with the sesskey of their own session.
        self::assertSame(200, $this->serve('/page/open', 'POST', post: ['sesskey' => self::SESSKEY])->getStatusCode());

        // The opt-out: #[Csrf(disabled: true)], a requirement of the decided action.
        self::assertSame(200, $this->serve('/page/open-opt-out', 'POST')->getStatusCode());
        self::assertSame(200, $this->serve('/api/receive', 'POST')->getStatusCode());
        self::assertSame(200, $this->serve('/page/neutral', 'POST')->getStatusCode());
    }

    private function moodleAccepts(string $service): void
    {
        webservice::$handler = static function (string $token) use ($service): array {
            $GLOBALS['__middag_test_token_seen'][] = $token;
            manager::set_user((object) ['id' => 42]);

            return ['service' => (object) ['shortname' => $service]];
        };
    }
}
