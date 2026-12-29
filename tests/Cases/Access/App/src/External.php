<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Access\App\src;

use Middag\Framework\Http\Attribute\Auth;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** What another system calls, by the entry of the plugin that has no session: the key is a token of a service of Moodle. */
#[Auth]
final readonly class External
{
    public function __construct(private World $world) {}

    #[Route('/v1/contracts', methods: ['POST'])]
    #[Route('/v1/contracts/{id}', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $this->world->ran();

        return new JsonResponse(['ok' => true]);
    }
}
