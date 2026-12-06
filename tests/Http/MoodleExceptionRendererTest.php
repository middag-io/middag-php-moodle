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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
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
    public function aRefusalTheKernelDidNotMapIsAnswered403(): void
    {
        $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer());

        // The kernel hands Moodle's refusal over as a 500; the renderer answers 403.
        $response = $renderer->render(new required_capability_exception('nopermissions'), Request::create('/x'), 500, 'server_error', 'Server Error', true);

        $this->assertSame(403, $response->getStatusCode());
    }

    private function render(Throwable $throwable, bool $json): Response
    {
        $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer());

        return $renderer->render($throwable, Request::create('/x'), 500, 'server_error', 'Server Error', $json);
    }
}
