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

use Middag\Moodle\Http\Security\MoodleApiFormatListener;
use Middag\Moodle\Http\Security\MoodleLoginPolicy;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * The login refusal is rendered by the framework's table, and the page asked
 * for survives the login through Moodle's `$SESSION->wantsurl`.
 *
 * @internal
 */
#[CoversClass(MoodleLoginPolicy::class)]
#[CoversClass(MoodleApiFormatListener::class)]
#[RunTestsInSeparateProcesses]
final class LoginRequiredRenderingTest extends AccessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['__middag_test_require_login_refuses'] = true;
    }

    #[Test]
    public function aBrowserRequestGets303ToTheLoginUrl(): void
    {
        $response = $this->serve('/page/secured', headers: ['Accept' => 'text/html']);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('https://moodle.test/login/index.php', $response->headers->get('Location'));
    }

    #[Test]
    public function anInertiaRequestGets409WithTheLocationHeader(): void
    {
        $response = $this->serve('/page/secured', headers: ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest']);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('https://moodle.test/login/index.php', $response->headers->get('X-Inertia-Location'));
    }

    #[Test]
    public function aJsonRequestGets401WithAChallenge(): void
    {
        $response = $this->serve('/page/secured', headers: ['Accept' => 'application/json']);

        self::assertSame(401, $response->getStatusCode());
        self::assertTrue($response->headers->has('WWW-Authenticate'));
    }

    #[Test]
    public function anApiControllerAlwaysAnswers401(): void
    {
        foreach ([['Accept' => 'text/html'], ['X-Inertia' => 'true'], []] as $headers) {
            $response = $this->serve('/api/undeclared', headers: $headers);

            self::assertSame(401, $response->getStatusCode(), json_encode($headers, JSON_THROW_ON_ERROR));
            self::assertTrue($response->headers->has('WWW-Authenticate'));
        }
    }

    #[Test]
    public function aBrowserRefusalSetsWantsurl(): void
    {
        $this->serve('/page/secured', headers: ['Accept' => 'text/html'], query: ['tab' => 'open']);

        self::assertSame('https://moodle.example/local/producta/index.php/page/secured?tab=open', $GLOBALS['SESSION']->wantsurl ?? null);
    }

    #[Test]
    public function anXhrOrUnsafeRefusalDoesNot(): void
    {
        $this->serve('/page/secured', headers: ['X-Requested-With' => 'XMLHttpRequest']);
        self::assertObjectNotHasProperty('wantsurl', $GLOBALS['SESSION']);

        $this->serve('/page/secured', 'POST', post: ['sesskey' => self::SESSKEY]);
        self::assertObjectNotHasProperty('wantsurl', $GLOBALS['SESSION']);
    }

    #[Test]
    public function wantsurlIsAlwaysOnTheWwwrootOrigin(): void
    {
        // The Host header is forged by the entry fixture (forged.example).
        $this->serve('/page/secured', headers: ['Accept' => 'text/html', 'Host' => 'evil.example']);
        self::assertStringStartsWith('https://moodle.example/', (string) $GLOBALS['SESSION']->wantsurl);
        self::assertStringNotContainsString('evil.example', (string) $GLOBALS['SESSION']->wantsurl);
        self::assertStringNotContainsString('forged.example', (string) $GLOBALS['SESSION']->wantsurl);

        // A path that fails the TargetPath rule is not written.
        unset($GLOBALS['SESSION']->wantsurl);
        $this->serve('/page/secured', headers: ['Accept' => 'text/html'], query: ['next' => "a\x01b"]);
        self::assertObjectNotHasProperty('wantsurl', $GLOBALS['SESSION']);
    }
}
