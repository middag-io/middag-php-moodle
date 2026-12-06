<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Routing\Fixture;

use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Attribute\Csrf;
use Middag\Moodle\Http\Controller\AbstractApiController;
use RuntimeException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * An API controller on the Moodle base, one action for each way it answers.
 *
 * @internal
 */
#[Auth(login: false)]
#[Csrf(disabled: true)]
final class BasesApiController extends AbstractApiController
{
    public function handle(): void {}

    #[Route(path: '/bases-api/ok', name: 'bases_api_ok')]
    public function ok(): JsonResponse
    {
        return $this->jsonResponse(['id' => 1]);
    }

    #[Route(path: '/bases-api/missing', name: 'bases_api_missing')]
    public function missing(): JsonResponse
    {
        return $this->notFound();
    }

    #[Route(path: '/bases-api/forbidden', name: 'bases_api_forbidden')]
    public function denied(): JsonResponse
    {
        return $this->forbidden();
    }

    #[Route(path: '/bases-api/unauthorized', name: 'bases_api_unauthorized')]
    public function noLogin(): JsonResponse
    {
        return $this->unauthorized();
    }

    #[Route(path: '/bases-api/invalid', name: 'bases_api_invalid')]
    public function invalid(): JsonResponse
    {
        return $this->errorResponse('Bad input', Response::HTTP_BAD_REQUEST);
    }

    #[Route(path: '/bases-api/boom', name: 'bases_api_boom')]
    public function boom(): Response
    {
        throw new RuntimeException('internal detail');
    }

    #[Route(path: '/bases-api/boom-debug', name: 'bases_api_boom_debug')]
    public function boomWithDebug(): JsonResponse
    {
        return $this->errorResponse('Failed', Response::HTTP_INTERNAL_SERVER_ERROR, ['trace' => 'x']);
    }
}
