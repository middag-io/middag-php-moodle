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

use Middag\Framework\Http\Security\Conformance\CsrfTokenVerifierConformanceTestCase;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Http\Security\MoodleSesskeyVerifier;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The framework's CSRF verifier kit on the Moodle sesskey verifier. Moodle
 * keeps one sesskey per session, so the token id is not honoured.
 *
 * @internal
 */
#[CoversClass(MoodleSesskeyVerifier::class)]
final class MoodleCsrfTokenVerifierConformanceTest extends CsrfTokenVerifierConformanceTestCase
{
    private const string SESSKEY = 'k3yOfThisSession';

    private ?MoodleSesskeyVerifier $verifier = null;

    private mixed $savedUser = null;

    private mixed $savedCfg = null;

    protected function setUp(): void
    {
        $this->savedUser = $GLOBALS['USER'] ?? null;
        $this->savedCfg = $GLOBALS['CFG'] ?? null;
        $GLOBALS['USER'] = (object) ['id' => 7];
        $GLOBALS['CFG'] = ($GLOBALS['CFG'] ?? null) instanceof stdClass ? $GLOBALS['CFG'] : new stdClass();
        $GLOBALS['CFG']->wwwroot = 'https://app.example.test';
        $GLOBALS['__middag_test_sesskey'] = self::SESSKEY;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_sesskey']);
        $GLOBALS['USER'] = $this->savedUser;
        $GLOBALS['CFG'] = $this->savedCfg;
    }

    protected function verifier(): CsrfTokenVerifierInterface
    {
        return $this->verifier ??= $this->build();
    }

    protected function sign(Request $request, string $tokenId): void
    {
        $request->request->set('sesskey', self::SESSKEY);
    }

    protected function signWith(Request $request, string $token): void
    {
        $request->request->set('sesskey', $token);
    }

    protected function honoursTokenId(): bool
    {
        return false;
    }

    /**
     * The verifier of another Moodle session: its sesskey is in force while
     * it answers, as it would be in that session's request.
     */
    protected function anotherSessionVerifier(): CsrfTokenVerifierInterface
    {
        $inner = $this->build();

        return new readonly class($inner) implements CsrfTokenVerifierInterface {
            public function __construct(private MoodleSesskeyVerifier $inner) {}

            public function getToken(Request $request, string $tokenId): string
            {
                return $this->inSession(fn (): string => $this->inner->getToken($request, $tokenId));
            }

            public function isRequestValid(Request $request, string $tokenId): bool
            {
                return $this->inSession(fn (): bool => $this->inner->isRequestValid($request, $tokenId));
            }

            /**
             * @template T
             *
             * @param callable(): T $call
             *
             * @return T
             */
            private function inSession(callable $call): mixed
            {
                $own = $GLOBALS['__middag_test_sesskey'];
                $GLOBALS['__middag_test_sesskey'] = 'anotherSession01';

                try {
                    return $call();
                } finally {
                    $GLOBALS['__middag_test_sesskey'] = $own;
                }
            }
        };
    }

    private function build(): MoodleSesskeyVerifier
    {
        $stack = new RequestStack();
        $stack->push(Request::create('https://app.example.test/'));

        return new MoodleSesskeyVerifier(new MoodleAuthenticator($stack));
    }
}
