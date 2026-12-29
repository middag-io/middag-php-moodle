<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

return [
    'a work that asks for a time does not wait' => [
        'by' => ['w10'],
        ['src/Bus/MoodleAdhocTransport.php', 'if ($delay instanceof DelayStamp && $delay->getDelay() > 0) {', 'if (false) {'],
    ],
];
