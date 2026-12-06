<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use Middag\Framework\Bus\Contract\CommandInterface;

/**
 * The command a fixture product queues on its adhoc transport.
 */
final readonly class FixtureCommand implements CommandInterface
{
    public function __construct(public string $marker) {}

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return ['marker' => $this->marker];
    }

    public static function fromPayload(array $payload): static
    {
        return new self((string) ($payload['marker'] ?? ''));
    }
}
