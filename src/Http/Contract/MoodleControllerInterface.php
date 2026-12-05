<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Contract;

use Middag\Framework\Http\Contract\ControllerInterface;
use Middag\Moodle\Http\EventListener\MoodlePreHandleListener;

/**
 * Moodle-specific controller contract.
 *
 * It adds one step to the framework's controller contract: {@see preHandle()},
 * which the adapter's {@see MoodlePreHandleListener} calls on
 * `kernel.controller` at priority 40, after the access gate (128), the token
 * share (118) and the route middleware (64). It carries the course and
 * enrolment check of `require_login($course, $cm)`, the one access step that
 * no framework port expresses. The contract holds no access flag: login,
 * capability and CSRF are decided by the gate from `#[Auth]`.
 *
 * @api
 */
interface MoodleControllerInterface extends ControllerInterface
{
    /**
     * Run the course and enrolment check of the route, before the arguments
     * and the action. A request the gate refused never reaches it.
     */
    public function preHandle(): void;
}
