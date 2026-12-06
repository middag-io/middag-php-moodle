<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

// One external function, callable over AJAX and through the fixture's
// service, whose tokens the product accepts on its cookieless entry.
$functions = [
    'local_fixturetwo_component' => [
        'classname' => 'local_fixturetwo\external\component',
        'methodname' => 'execute',
        'description' => 'The component that serves the call and the gate outcome of its hello route.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
];

$services = [
    'Fixture two API' => [
        'functions' => ['local_fixturetwo_component'],
        'shortname' => 'fixturetwo_api',
        'restrictedusers' => 0,
        'enabled' => 1,
    ],
];
