<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime;

use core\check\check;
use core\check\result;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Logging\ErrorLogLogger;

/**
 * The status check that says that a plugin does not start, for Moodle's status
 * report.
 *
 * The plugin returns `new MoodleStartCheck(Kernel::class)` from its
 * `<component>_status_checks()` callback. It starts the kernel when the report
 * renders, or reads the failure that this process already had. The report shows
 * the class of the cause; its message goes to the log only, because it may
 * quote a setting.
 *
 * @api
 */
final class MoodleStartCheck extends check
{
    /**
     * @param class-string<Kernel> $kernelClass the plugin's `Kernel`
     */
    public function __construct(
        private readonly string $kernelClass,
    ) {
        $this->component = $kernelClass::component()->componentName();
    }

    public function get_name(): string
    {
        return 'Start of ' . $this->component;
    }

    public function get_result(): result
    {
        try {
            $this->kernelClass::init();
        } catch (KernelBootException $exception) {
            $cause = $exception->getPrevious() ?? $exception;

            if (!$exception->isRepeat()) {
                ErrorLogLogger::filtered()->critical($exception->getMessage(), ['exception' => $cause]);
            }

            return new result(
                result::ERROR,
                s($this->component) . ': the plugin does not start.',
                'Cause: ' . s($cause::class) . '. The message is in the server log.',
            );
        }

        return new result(result::OK, s($this->component) . ': the plugin starts.');
    }
}
