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

use core\output\html_writer;
use core\output\renderable;
use core\output\renderer_base;
use core\output\templatable;

/**
 * Generic MIDDAG widget renderable.
 *
 * Mounts a front-end widget into a Moodle page via the
 * {@code {component}/launcher} AMD module. Product-agnostic port of the former
 * plugin {@code output\widget}: the caller names the owning frankenstyle
 * component, so the adapter carries no plugin reference.
 *
 * @internal
 */
class Widget implements renderable, templatable
{
    /** @var string Unique DOM id for this widget mount point. */
    public string $moduleId;

    /**
     * @param string               $widget    front-end widget name to mount
     * @param string               $component frankenstyle owning component
     * @param array<string, mixed> $params    props passed to the widget
     */
    public function __construct(
        public string $widget,
        public string $component,
        public array $params = [],
    ) {
        $this->moduleId = html_writer::random_id('middag-module-');
    }

    /**
     * @param null|renderer_base $output
     *
     * @return array<string, mixed>
     */
    public function export_for_template(?renderer_base $output): array
    {
        global $PAGE;

        $PAGE->requires->js_call_amd(
            $this->component . '/launcher',
            'init',
            [$this->widget, $this->moduleId, $this->params],
        );

        return [
            'modules' => [
                [
                    'module_id' => $this->moduleId,
                ],
            ],
        ];
    }
}
