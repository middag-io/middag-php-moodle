<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http;

use core_date;
use DateTimeZone;
use Middag\Framework\Shared\Contract\InputTimeZoneProviderInterface;

/**
 * The input time zone of the framework's date rule on Moodle: the time zone of
 * the current user, as Moodle shows dates to that user (MDL-028, item 47).
 *
 * It asks `core_date::get_user_timezone_object()` on every read, so the answer
 * follows the user of the request:
 *  - `$CFG->forcetimezone`, when the site forces one, wins over the user's own
 *    setting;
 *  - otherwise the user's `timezone`, and the server time zone of the site
 *    when the user keeps the default (`99`);
 *  - with no user (not logged in, CLI, cron), the server time zone of the
 *    site.
 *
 * A date-time a person typed without an offset (`2026-12-11T10:00`) is then
 * read in that zone, and a calendar date becomes 00:00 there. The request
 * never chooses the zone.
 *
 * The adapter does not bind it: `MoodleBootstrap::configure()` leaves the
 * framework default (UTC) in place, and the plugin's composition root binds
 * this class to `InputTimeZoneProviderInterface` when it wants the user's time
 * zone.
 *
 * @api
 */
final readonly class MoodleInputTimeZoneProvider implements InputTimeZoneProviderInterface
{
    public function inputTimeZone(): DateTimeZone
    {
        return core_date::get_user_timezone_object();
    }
}
