<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// The plugin of the cases. It exists only in the site of Host/site.

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

$plugin->component = 'local_cases';
$plugin->version = 2026122900;
$plugin->release = '1.4.2';
$plugin->requires = 2024100700;
