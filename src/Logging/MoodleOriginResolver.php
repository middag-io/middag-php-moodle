<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Logging;

use Middag\Framework\Logging\Contract\OriginResolverInterface;
use Middag\Framework\Logging\NullOriginResolver;

/**
 * Says by which way in the work of a line began: `cli` for a script of Moodle,
 * and `web` or `rest` for a request. The network address of who asked is data of
 * that person and is never in the line.
 *
 * With no binding, the framework's own resolver also tells a work of the queue
 * (`task`) and one that a schedule started (`cron`).
 *
 * Public surface: the consumer's composition root registers this concrete for
 * the framework `OriginResolverInterface`.
 *
 * @api
 */
final readonly class MoodleOriginResolver implements OriginResolverInterface
{
    public function resolve(): string
    {
        if (defined('CLI_SCRIPT') && CLI_SCRIPT) {
            return 'cli';
        }

        return (new NullOriginResolver())->resolve();
    }
}
