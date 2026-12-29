<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Schedule\App\src;

use Middag\Framework\Bus\Attribute\RecurringCommand;

#[RecurringCommand(cron: '30 1 * * *', schedule: 'local_early')]
final class LocalEarly {}
