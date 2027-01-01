<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace local_cases\app;

use Middag\Moodle\Tests\Cases\Host\CaseKernel;

require_once __DIR__ . '/../../lib.php';

/** The kernel of the page, of the cron and of the command line: it starts what the test left written. */
final class Kernel extends CaseKernel
{
    protected static function started(): array
    {
        global $CFG;

        return unserialize((string) file_get_contents($CFG->dataroot . '/cases-application'));
    }
}
