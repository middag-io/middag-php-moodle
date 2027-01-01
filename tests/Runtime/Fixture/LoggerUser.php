<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use Psr\Log\LoggerInterface;

/** @internal */
final readonly class LoggerUser
{
    public function __construct(public LoggerInterface $logger) {}
}
