<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

/*
 * Fixture plugin of the integration suite: one of the two products that run
 * in the same process. Installed into a test Moodle only, never shipped.
 */

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

$plugin->component = 'local_fixturetwo';
$plugin->version = 2026120601;
$plugin->requires = 2024100700;
$plugin->maturity = MATURITY_ALPHA;
$plugin->release = 'fixture';
