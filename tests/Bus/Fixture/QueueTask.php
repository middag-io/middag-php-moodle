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

use Middag\Moodle\Bus\AbstractMessengerAdhocTask;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;

/**
 * The adhoc task of the fixture queue.
 *
 * @internal
 */
final class QueueTask extends AbstractMessengerAdhocTask
{
    protected static function kernelClass(): string
    {
        return ProductAKernel::class;
    }
}
