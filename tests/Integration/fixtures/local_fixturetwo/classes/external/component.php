<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace local_fixturetwo\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_fixturetwo\app\HomeController;
use local_fixturetwo\app\Kernel;

/**
 * The fixture's external function: the component of the kernel that answers
 * and the gate's outcome for the product's hello route, as Moodle's AJAX
 * service or its web-service server runs it.
 */
final class component extends external_api
{
    public static function execute_parameters(): external_function_parameters
    {
        return new external_function_parameters([]);
    }

    /**
     * @return array{component: string, outcome: string}
     */
    public static function execute(): array
    {
        self::validate_context(context_system::instance());

        return [
            'component' => Kernel::component()->componentName(),
            'outcome' => Kernel::decideForAction(HomeController::class, 'hello')->name,
        ];
    }

    public static function execute_returns(): external_single_structure
    {
        return new external_single_structure([
            'component' => new external_value(PARAM_COMPONENT, 'The component of the kernel that answered'),
            'outcome' => new external_value(PARAM_ALPHANUMEXT, 'The access outcome of the hello route'),
        ]);
    }
}
