<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// Gives the server of the cases to the areas of the cases, as an administrator does on the screen.

use core_cache\config_writer;

define('CLI_SCRIPT', true);

require __DIR__ . '/../../../config.php';

if (!isset(config_writer::instance()->get_all_stores()['cases'])) {
    config_writer::instance()->add_store_instance('cases', 'cases');
}

foreach (['cases', 'neighbour'] as $area) {
    config_writer::instance()->set_definition_mappings("local_cases/{$area}", ['cases']);
}
