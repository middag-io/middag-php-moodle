<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Output;

use core\output\plugin_renderer_base;

/**
 * Extension point for the renderers of a plugin.
 *
 * Plugin extension renderers (e.g. `{component}\output\extensions`) extend
 * this class rather than `plugin_renderer_base` directly. It adds nothing to
 * `plugin_renderer_base` yet.
 *
 * @api
 */
abstract class MoodleRenderer extends plugin_renderer_base {}
