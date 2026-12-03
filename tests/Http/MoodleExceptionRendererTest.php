<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http;

use core\exception\require_login_exception;
use core\exception\required_capability_exception;
use Middag\Framework\Http\DefaultExceptionRenderer;
use Middag\Moodle\Http\MoodleExceptionRenderer;
use Middag\Moodle\Logging\ErrorLogLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use RuntimeException;
use stdClass;
use Stringable;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Test MoodleExceptionRenderer.
 *
 * @internal
 */
#[CoversClass(MoodleExceptionRenderer::class)]
final class MoodleExceptionRendererTest extends TestCase
{
    private mixed $prevOutput;

    private mixed $prevSession;

    protected function setUp(): void
    {
        $this->prevOutput = $GLOBALS['OUTPUT'] ?? null;
        $this->prevSession = $GLOBALS['SESSION'] ?? null;
        // A login refusal sends to the login page only a caller who is not
        // logged in; each test says which caller it is.
        $GLOBALS['__middag_test_isloggedin'] = false;
    }

    protected function tearDown(): void
    {
        $GLOBALS['OUTPUT'] = $this->prevOutput;
        $GLOBALS['SESSION'] = $this->prevSession;
        unset($GLOBALS['__middag_test_isloggedin'], $GLOBALS['__middag_test_isguest']);
    }

    #[Test]
    public function aMissingCapabilityAnswers403InsteadOfServerError(): void
    {
        $response = $this->render(new required_capability_exception('nopermissions'), true);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString('forbidden', (string) $response->getContent());
    }

    #[Test]
    public function aMissingCapabilityAnswers403ForBrowsersToo(): void
    {
        $this->assertSame(403, $this->render(new required_capability_exception('nopermissions'), false)->getStatusCode());
    }

    #[Test]
    public function aBrowserWithoutTheCapabilityGetsMoodlesPermissionPage(): void
    {
        $GLOBALS['OUTPUT'] = new class {
            public function fatal_error($message, $moreinfourl, $link, $backtrace, $debuginfo = null, $errorcode = ''): string
            {
                return '<moodle-error-page code="' . $errorcode . '">' . $message . '</moodle-error-page>';
            }
        };

        $response = $this->render(new required_capability_exception('nopermissions'), false);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString('<moodle-error-page code="nopermissions">', (string) $response->getContent());
    }

    #[Test]
    public function aBrowserGetsTheGeneric403WhenMoodleCannotRenderItsErrorPage(): void
    {
        $GLOBALS['OUTPUT'] = new class {
            public function fatal_error($message, $moreinfourl, $link, $backtrace, $debuginfo = null, $errorcode = ''): string
            {
                throw new RuntimeException('page not set up');
            }
        };

        $response = $this->render(new required_capability_exception('nopermissions'), false);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringNotContainsString('moodle-error-page', (string) $response->getContent());
    }

    #[Test]
    public function aBrowserThatMustLogInIsRedirectedToTheLoginPage(): void
    {
        $GLOBALS['SESSION'] = new stdClass();

        $response = $this->render(new require_login_exception('requireloginerror'), false);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('https://moodle.test/login/index.php', $response->getTargetUrl());
        // Moodle returns the user here after the login.
        $this->assertSame('https://moodle.test/local/example/index.php/x', $GLOBALS['SESSION']->wantsurl);
    }

    #[Test]
    public function aLoggedInBrowserRefusedByTheLoginCheckGetsTheErrorPageNotTheLoginPage(): void
    {
        // Logged in, but not enrolled, or the course is hidden: logging in
        // again would not help.
        $GLOBALS['__middag_test_isloggedin'] = true;
        $GLOBALS['SESSION'] = new stdClass();
        $GLOBALS['OUTPUT'] = new class {
            public function fatal_error($message, $moreinfourl, $link, $backtrace, $debuginfo = null, $errorcode = ''): string
            {
                return '<moodle-error-page code="' . $errorcode . '">' . $message . '</moodle-error-page>';
            }
        };

        $response = $this->render(new require_login_exception('requireloginerror'), false);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString('<moodle-error-page', (string) $response->getContent());
        $this->assertObjectNotHasProperty('wantsurl', $GLOBALS['SESSION']);
    }

    #[Test]
    public function aLoggedInJsonCallerRefusedByTheLoginCheckIsForbiddenNotUnauthenticated(): void
    {
        $GLOBALS['__middag_test_isloggedin'] = true;

        $response = $this->render(new require_login_exception('requireloginerror'), true);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString('forbidden', (string) $response->getContent());
    }

    #[Test]
    public function aGuestBrowserRefusedByTheLoginCheckIsSentToTheLoginPage(): void
    {
        $GLOBALS['__middag_test_isloggedin'] = true;
        $GLOBALS['__middag_test_isguest'] = true;
        $GLOBALS['SESSION'] = new stdClass();

        $response = $this->render(new require_login_exception('requireloginerror'), false);

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    #[Test]
    public function theReturnUrlComesFromMoodleNotFromTheRequestHost(): void
    {
        $GLOBALS['SESSION'] = new stdClass();
        $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer());
        $request = Request::create('https://evil.example/x', server: ['HTTP_HOST' => 'evil.example']);

        $renderer->render(new require_login_exception('requireloginerror'), $request, 500, 'server_error', 'Server Error', false);

        $this->assertStringStartsWith('https://moodle.test/', $GLOBALS['SESSION']->wantsurl);
    }

    #[Test]
    public function anInertiaVisitThatMustLogInIsSentToTheLoginPageWithAFullVisit(): void
    {
        $GLOBALS['SESSION'] = new stdClass();
        $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer());
        $request = Request::create('/x', server: ['HTTP_X_INERTIA' => 'true']);

        $response = $renderer->render(new require_login_exception('requireloginerror'), $request, 500, 'server_error', 'Server Error', false);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('https://moodle.test/login/index.php', $response->headers->get('X-Inertia-Location'));
    }

    #[Test]
    public function aLoginRequirementAnswers401(): void
    {
        $response = $this->render(new require_login_exception('requireloginerror'), true);

        $this->assertSame(401, $response->getStatusCode());
        $this->assertStringContainsString('unauthenticated', (string) $response->getContent());
    }

    #[Test]
    public function otherErrorsKeepTheStatusTheKernelResolved(): void
    {
        $response = $this->render(new RuntimeException('boom'), true);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('server_error', (string) $response->getContent());
    }

    #[Test]
    public function anUnmappedExceptionIsLoggedWithItsTraceAndAnswers500(): void
    {
        $logger = $this->spyLogger();
        $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer(), $logger);
        $boom = new RuntimeException('boom');

        $response = $renderer->render($boom, Request::create('/x', 'POST'), 500, 'server_error', 'Server Error', true);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertCount(1, $logger->records);
        $this->assertSame(LogLevel::ERROR, $logger->records[0]['level']);
        $this->assertStringContainsString('Uncaught RuntimeException answered 500 on POST /x: boom', $logger->records[0]['message']);
        $this->assertStringContainsString('#0 ', $logger->records[0]['message']);
        $this->assertStringContainsString(__FUNCTION__ . '()', $logger->records[0]['message']);
        $this->assertSame($boom, $logger->records[0]['context']['exception']);
    }

    #[Test]
    public function theLoggedTraceCarriesNoArgumentValues(): void
    {
        $logger = $this->spyLogger();
        $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer(), $logger);
        $previous = ini_set('zend.exception_ignore_args', '0');

        try {
            $boom = $this->failWith('s3cr3t-token');
        } finally {
            ini_set('zend.exception_ignore_args', (string) $previous);
        }

        $renderer->render($boom, Request::create('/x'), 500, 'server_error', 'Server Error', true);

        $this->assertStringContainsString('->failWith()', $logger->records[0]['message']);
        $this->assertStringNotContainsString('s3cr3t-token', $logger->records[0]['message']);
    }

    #[Test]
    public function theErrorLogLoggerWritesTheServerErrorToTheErrorLogAndNothingToThePage(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'middag-error-log');
        $previous = ini_set('error_log', $file);

        try {
            $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer(), new ErrorLogLogger());
            $response = $renderer->render(new RuntimeException('boom'), Request::create('/x'), 500, 'server_error', 'Server Error', true);
            $logged = (string) file_get_contents($file);
        } finally {
            ini_set('error_log', (string) $previous);
            @unlink($file);
        }

        $this->expectOutputString('');
        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('[middag.error] Uncaught RuntimeException answered 500 on GET /x: boom', $logged);
    }

    #[Test]
    public function aLoggerThatThrowsStillAnswers500AndLeavesALineInTheErrorLog(): void
    {
        $logger = new class extends AbstractLogger {
            public function log($level, string|Stringable $message, array $context = []): void
            {
                throw new RuntimeException('logger down');
            }
        };
        $file = (string) tempnam(sys_get_temp_dir(), 'middag-error-log');
        $previous = ini_set('error_log', $file);

        try {
            $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer(), $logger);
            $response = $renderer->render(new RuntimeException('boom'), Request::create('/x'), 500, 'server_error', 'Server Error', true);
            $logged = (string) file_get_contents($file);
        } finally {
            ini_set('error_log', (string) $previous);
            @unlink($file);
        }

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('[middag.error] Logger failed (RuntimeException) while recording a 500 answer.', $logged);
    }

    #[Test]
    public function aClientErrorIsNotLogged(): void
    {
        $logger = $this->spyLogger();
        $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer(), $logger);

        $response = $renderer->render(new RuntimeException('no route'), Request::create('/x'), 404, 'not_found', 'Not Found', true);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame([], $logger->records);
    }

    #[Test]
    public function aRefusalTheKernelDidNotMapIsAnswered403AndNotLogged(): void
    {
        $logger = $this->spyLogger();
        $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer(), $logger);

        // The kernel hands Moodle's refusal over as a 500; the renderer answers 403.
        $response = $renderer->render(new required_capability_exception('nopermissions'), Request::create('/x'), 500, 'server_error', 'Server Error', true);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame([], $logger->records);
    }

    private function failWith(string $secret): RuntimeException
    {
        try {
            throw new RuntimeException('failed with ' . strlen($secret) . ' chars');
        } catch (RuntimeException $runtimeException) {
            return $runtimeException;
        }
    }

    /**
     * @return AbstractLogger&object{records: list<array{level: string, message: string, context: array<string, mixed>}>}
     */
    private function spyLogger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
            public array $records = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
            }
        };
    }

    private function render(Throwable $throwable, bool $json): Response
    {
        $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer());

        return $renderer->render($throwable, Request::create('/x'), 500, 'server_error', 'Server Error', $json);
    }
}
