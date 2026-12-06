<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Logging\Fixture;

use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/** A logger whose every line fails. */
final class ThrowingLogger extends AbstractLogger
{
    public function log($level, string|Stringable $message, array $context = []): void
    {
        throw new RuntimeException('the logger is down');
    }
}
