<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Ports;

use Middag\Framework\Database\Conformance\ConnectionDialectConformanceTestCase;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The framework's connection and dialect kit against the site's real
 * database (the engine of the job: PostgreSQL, MySQL or MariaDB).
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
final class MoodleConnectionDialectPortTest extends ConnectionDialectConformanceTestCase
{
    protected function createConnection(): ConnectionAdapterInterface
    {
        global $DB;

        return new MoodleConnectionAdapter($DB);
    }
}
