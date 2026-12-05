<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security\Fixture;

use Middag\Framework\Http\Attribute\Auth;
use Middag\Moodle\Http\Controller\AbstractApiController;
use Middag\Moodle\Security\Attribute\Sesskey;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * API routes with each access declaration.
 *
 * @internal
 */
final class AccessApiController extends AbstractApiController
{
    /** The Moodle page setup is not what these tests prove. */
    public function handle(): void {}

    public function undeclared(): JsonResponse
    {
        return $this->ran('undeclared');
    }

    #[Auth(login: false)]
    public function hook(): JsonResponse
    {
        return $this->ran('hook');
    }

    #[Auth(login: false)]
    #[Sesskey(require: false)]
    public function receive(): JsonResponse
    {
        return $this->ran('receive');
    }

    #[Auth(capabilities: ['orders.manage'])]
    public function orders(): JsonResponse
    {
        return $this->ran('orders');
    }

    private function ran(string $action): JsonResponse
    {
        AccessLog::$events[] = 'action';

        return new JsonResponse(['action' => $action, 'user' => $GLOBALS['USER']->id ?? null]);
    }
}
