<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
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

    private function render(Throwable $throwable, bool $json): Response
    {
        $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer());

        return $renderer->render($throwable, Request::create('/x'), 500, 'server_error', 'Server Error', $json);
    }
}
