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
 * Stand-ins for Moodle's clock service, read through `core\di`, for the queue
 * transports. The clock answers the time of the in-memory adhoc queue, so a test moves
 * Moodle's time by changing one number.
 */
if (!interface_exists('core\clock', false)) {
    eval('namespace core; interface clock { public function time(): int; }');
}

if (!class_exists('core\di', false)) {
    eval('namespace core; final class di { public static function get(string $id): object { return new class implements \core\clock { public function time(): int { return isset($GLOBALS["__middag_test_live_adhoc"]) ? $GLOBALS["__middag_test_live_adhoc"]["now"]() : time(); } }; } }');
}
