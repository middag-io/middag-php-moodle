<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

$definitions = [
    'app' => [
        'mode' => cache_store::MODE_APPLICATION,
    ],
    // The pool of the cases of cache, and one that is not ours.
    'cases' => [
        'mode' => cache_store::MODE_APPLICATION,
    ],
    'neighbour' => [
        'mode' => cache_store::MODE_APPLICATION,
    ],
];
