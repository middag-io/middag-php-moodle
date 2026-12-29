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
use Psr\Log\LoggerInterface;
use Stringable;

/** The log that a plugin has of its own: the one that the case reads, or a broken one. */
final class PluginLogger extends AbstractLogger
{
    public function __construct(private readonly LoggerInterface $log) {}

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->log->log($level, $message, $context);
    }
}
