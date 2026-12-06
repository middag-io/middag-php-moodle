<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// The area behind the cache.app service of the fixture's container.

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

$definitions = [
    'app' => [
        'mode' => cache_store::MODE_APPLICATION,
    ],
];
