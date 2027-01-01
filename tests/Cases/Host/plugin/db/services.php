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

$functions = [];

$services = [
    'Cases API' => [
        'functions' => [],
        'shortname' => 'cases_api',
        'restrictedusers' => 0,
        'enabled' => 1,
    ],
];
