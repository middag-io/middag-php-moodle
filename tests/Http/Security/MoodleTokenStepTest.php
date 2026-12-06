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

use core\session\manager;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Request;
use webservice;

/**
 * Only the serving product's main request authenticates a token.
 *
 * @internal
 */
#[CoversClass(MoodleAuthenticator::class)]
#[RunTestsInSeparateProcesses]
final class MoodleTokenStepTest extends AccessTestCase
{
    #[Test]
    public function aSubRequestOfAGuestProductNeverAuthenticatesAToken(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $this->install(['shop_api']);
        webservice::$handler = static function (string $token): array {
            $GLOBALS['__middag_test_token_seen'][] = $token;
            manager::set_user((object) ['id' => 42]);

            return ['service' => (object) ['shortname' => 'shop_api']];
        };

        // The product does not serve this script: its request is a sub-request,
        // even as the first one on its stack.
        $request = Request::create('/api/orders');
        $request->headers->set('Authorization', 'Bearer tok');

        $response = ProductAKernel::handleRequest($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(7, self::json($response)['user'] ?? null);
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS);
    }
}
