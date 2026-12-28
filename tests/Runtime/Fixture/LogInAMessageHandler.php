<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use Middag\Framework\Logging\LogTrace;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Keeps what the log says of the line that it writes.
 *
 * @internal
 */
#[AsMessageHandler]
final class LogInAMessageHandler
{
    /** @var array<string, mixed> */
    public static array $line = [];

    public function __construct(private readonly LogTrace $trace) {}

    public function __invoke(LogInAMessage $message): void
    {
        self::$line = $this->trace->of('work_started');
    }
}
