<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Controller;

use Middag\Moodle\Http\Controller\AbstractApiController;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessTestCase;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;

/**
 * The API base asks nothing of the request that the gate has not asked.
 *
 * @internal
 */
#[CoversClass(AbstractApiController::class)]
#[RunTestsInSeparateProcesses]
final class ApiBasePublicRouteTest extends AccessTestCase
{
    #[Test]
    public function aDeclaredPublicRouteAnswersWithoutSessionOrToken(): void
    {
        $GLOBALS['__middag_test_require_login_refuses'] = true;
        $GLOBALS['USER'] = (object) ['id' => 0];

        $response = $this->serve('/api/hook');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame('hook', self::json($response)['action'] ?? null);
        self::assertArrayNotHasKey('__middag_test_require_login_calls', $GLOBALS);

        // A webhook POST that declares both opt-outs.
        self::assertSame(200, $this->serve('/api/receive', 'POST')->getStatusCode());
    }

    #[Test]
    public function theBaseCarriesNoAccessStep(): void
    {
        $base = new ReflectionClass(AbstractApiController::class);
        $forbidden = ['disableAuthentication', 'requiresAuthentication', 'isWsRequest', 'authenticateRoute', 'authenticateApiRequest', 'authenticateViaWstoken', 'acceptedTokenServices', 'resolveApiToken', 'extractBearerToken', 'requireLogin', 'verifyCsrf'];

        foreach ($forbidden as $name) {
            self::assertFalse($base->hasMethod($name), $name);
        }

        $code = (string) file_get_contents((string) $base->getFileName());
        foreach (['webservice', 'wstoken', 'Bearer', 'require_login', 'sesskey', 'NO_MOODLE_COOKIES', 'set_user'] as $needle) {
            self::assertStringNotContainsString($needle, $this->codeOnly($code), $needle);
        }

        self::assertSame([], array_map(
            static fn (ReflectionMethod $method): string => $method->getName(),
            array_filter($base->getMethods(), static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === AbstractApiController::class && str_contains(strtolower($method->getName()), 'auth') && $method->getName() !== 'unauthorized'),
        ));
    }

    private function codeOnly(string $code): string
    {
        $kept = '';

        foreach (PhpToken::tokenize($code) as $token) {
            if (!$token->is([T_COMMENT, T_DOC_COMMENT])) {
                $kept .= $token->text;
            }
        }

        return $kept;
    }
}
