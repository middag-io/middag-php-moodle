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

use core\lock\lock;
use core\lock\lock_config;
use Middag\Framework\Bus\Conformance\RecurringTurnConformanceTestCase;
use Middag\Framework\Bus\Contract\RecurringTurnInterface;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Middag\Moodle\Bus\MoodleRecurringTurn;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The framework's turn kit against the site's lock factory, with the other run
 * on a second database connection.
 *
 * @internal
 */
#[CoversClass(MoodleRecurringTurn::class)]
final class MoodleRecurringTurnPortTest extends RecurringTurnConformanceTestCase
{
    protected function createTurn(): RecurringTurnInterface
    {
        return new MoodleRecurringTurn('local_fixtureone');
    }

    protected function whileAnotherProcessRuns(RecurringCommandDeclaration $declaration, callable $meanwhile): void
    {
        global $CFG, $DB;

        $own = $DB;
        $other = moodle_database::get_driver_instance($CFG->dbtype, $CFG->dblibrary);
        $other->connect($CFG->dbhost, $CFG->dbuser, $CFG->dbpass, $CFG->dbname, $CFG->prefix, $CFG->dboptions);

        // The factory keeps the handle that is global when it is built.
        $DB = $other;

        try {
            $held = lock_config::get_lock_factory('cron')->get_lock((new MoodleRecurringTurn('local_fixtureone'))->resource($declaration), 0);
        } finally {
            $DB = $own;
        }

        self::assertInstanceOf(lock::class, $held);

        try {
            $meanwhile();
        } finally {
            $held->release();
            $other->dispose();
        }
    }
}
