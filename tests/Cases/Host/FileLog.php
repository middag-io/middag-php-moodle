<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

use Psr\Log\AbstractLogger;
use Stringable;

/** A log that the processes of a case share. */
final class FileLog extends AbstractLogger
{
    public function __construct(private readonly string $file) {}

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        file_put_contents($this->file, json_encode([$level, (string) $message, array_filter($context, is_scalar(...))], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND | LOCK_EX);
    }

    /** @return list<array{0: string, 1: string, 2: array<string, mixed>}> the lines since the last time */
    public function read(): array
    {
        $lines = is_file($this->file) ? array_filter(explode("\n", (string) file_get_contents($this->file))) : [];
        @unlink($this->file);

        return array_values(array_map(static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), $lines));
    }
}
