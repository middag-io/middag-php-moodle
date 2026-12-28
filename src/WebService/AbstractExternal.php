<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\WebService;

use core_external\external_api;

/**
 * Extension point for the external functions of a plugin.
 *
 * Plugin nominal external classes (registered in `db/services.php`) extend
 * this abstract. It adds nothing to Moodle's `external_api` yet.
 *
 * Usage:
 *   class my_plugin_external extends AbstractExternal { … }
 *
 * @api
 */
abstract class AbstractExternal extends external_api {}
