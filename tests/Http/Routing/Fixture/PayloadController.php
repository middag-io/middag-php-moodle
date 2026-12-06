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
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

/**
 * Actions that take a DTO from the body and from the query string.
 *
 * @internal
 */
#[Auth(login: false)]
#[Csrf(disabled: true)]
final class PayloadController
{
    public function store(#[MapRequestPayload] PayloadInput $input): JsonResponse
    {
        return new JsonResponse(['name' => $input->name, 'quantity' => $input->quantity, 'type' => $input::class]);
    }

    public function search(#[MapQueryString] PayloadQuery $query): JsonResponse
    {
        return new JsonResponse(['term' => $query->term, 'page' => $query->page]);
    }
}
