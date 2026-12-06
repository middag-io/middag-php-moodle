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

use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The `debug` member reaches a 5xx body only when `kernel.debug` is true, and
 * `kernel.debug` is Moodle's: `debugdisplay` on and developer debugging. A 4xx
 * body never carries it.
 *
 * @internal
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
final class KernelDebugErrorBodyTest extends EntryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        EntryComposition::install(ProductAKernel::class, 'local_producta');
    }

    #[Test]
    public function theDebugMemberReachesA5xxBodyOnlyWithDeveloperDebuggingShown(): void
    {
        global $CFG;

        $CFG->debugdisplay = true;
        $shown = $this->json(ProductAKernel::handleRequest($this->failing()));

        self::assertArrayHasKey('debug', $shown);
        self::assertStringContainsString('secret-detail-9c1d', json_encode($shown['debug'], JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function withoutDebugDisplayTheBodyIsTheStatusTextOnly(): void
    {
        $body = $this->json(ProductAKernel::handleRequest($this->failing()));

        self::assertArrayNotHasKey('debug', $body);
        self::assertSame('server_error', $body['error']);
        self::assertStringNotContainsString('secret-detail-9c1d', json_encode($body, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function aUserOutsideTheDebugUsersGetsTheStatusTextOnly(): void
    {
        global $CFG;

        $CFG->debugdisplay = true;
        $GLOBALS['__middag_test_debug_level'] = 15;
        $GLOBALS['__middag_test_debugusers'] = [99];

        try {
            $body = $this->json(ProductAKernel::handleRequest($this->failing()));
        } finally {
            unset($GLOBALS['__middag_test_debug_level'], $GLOBALS['__middag_test_debugusers']);
        }

        self::assertArrayNotHasKey('debug', $body);
    }

    #[Test]
    public function aFourHundredNeverCarriesTheDebugMember(): void
    {
        global $CFG;

        $CFG->debugdisplay = true;
        $request = Request::create('/no-such-route');
        $request->headers->set('Accept', 'application/json');

        $response = ProductAKernel::handleRequest($request);

        self::assertSame(404, $response->getStatusCode());
        self::assertArrayNotHasKey('debug', $this->json($response));
    }

    private function failing(): Request
    {
        $request = Request::create('/fail');
        $request->headers->set('Accept', 'application/json');

        return $request;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(Response $response): array
    {
        self::assertGreaterThanOrEqual(400, $response->getStatusCode());

        return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
