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

use Middag\Framework\Bus\Contract\CommandInterface;

/**
 * A command the fixture handler runs in one of four ways.
 *
 * @internal
 */
final readonly class QueuedCommand implements CommandInterface
{
    public const string OK = 'ok';

    public const string FAIL = 'fail';

    public const string RECOVERABLE = 'recoverable';

    public const string UNRECOVERABLE = 'unrecoverable';

    public function __construct(
        public string $value = 'v',
        public string $mode = self::OK,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return ['value' => $this->value, 'mode' => $this->mode];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): static
    {
        return new self((string) ($payload['value'] ?? ''), (string) ($payload['mode'] ?? self::OK));
    }
}
