<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use Middag\Framework\Bus\Attribute\Delivery;
use Middag\Framework\Bus\Contract\CommandInterface;
use Middag\Framework\Bus\Enum\OnLost;

/**
 * A command that must not run twice.
 *
 * @internal
 */
#[Delivery(onLost: OnLost::Hold)]
final readonly class HeldCommand implements CommandInterface
{
    public static function fromPayload(array $payload): static
    {
        return new self();
    }

    public function toPayload(): array
    {
        return [];
    }
}
