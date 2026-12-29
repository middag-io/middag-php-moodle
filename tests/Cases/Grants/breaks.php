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
    'the last day is not kept' => [
        'by' => ['g23'],
        ['src/Support/EnrolSupport.php', '$timeend ?? ($current ? (int) ($current->timeend ?? 0) : 0)', '0'],
    ],
];
