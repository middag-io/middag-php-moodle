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
use Middag\Moodle\Runtime\Loader\MoodleDatarootCode;

/**
 * The status check of the files of code in the root of `moodledata`.
 *
 * The plugin returns `new MoodleDatarootCodeCheck('local_example', [...])` from
 * its `<component>_status_checks()` callback, with the names that it gives to
 * `MoodleHookfileLoader`. It warns about a file that does not run and about one
 * that runs without a hash, and shows the hash found, so that it can be
 * approved.
 *
 * @api
 */
final class MoodleDatarootCodeCheck extends check
{
    /**
     * @param list<string> $fileNames
     */
    public function __construct(
        private readonly string $componentName,
        private readonly array $fileNames = ['middaglib_hooks.php'],
    ) {
        $this->component = $componentName;
    }

    public function get_name(): string
    {
        return 'Code in the data folder of ' . $this->componentName;
    }

    public function get_result(): result
    {
        global $CFG;

        $lines = [];

        foreach ($this->fileNames as $name) {
            $path = $CFG->dataroot . '/' . $name;

            if (!is_file($path)) {
                continue;
            }

            $file = MoodleDatarootCode::inspect($this->componentName, $path);
            $text = match ($file->state) {
                MoodleDatarootCode::OFF => 'is not loaded: the setting ' . MoodleDatarootCode::SWITCH . ' is off',
                MoodleDatarootCode::CHANGED => 'is not loaded: its content does not have the approved hash',
                MoodleDatarootCode::UNPINNED => 'runs with no approved hash, so a change to it is not noticed',
                MoodleDatarootCode::UNREADABLE => 'is not loaded: the file or its settings could not be read',
                default => null,
            };

            if ($text !== null) {
                $lines[] = sprintf('%s %s. SHA-256 found: %s', s($name), $text, s($file->hash));
            }
        }

        if ($lines === []) {
            return new result(result::OK, s($this->componentName) . ': no code in the data folder needs attention.');
        }

        return new result(
            result::WARNING,
            s($this->componentName) . ': code in the data folder needs attention.',
            '<ul><li>' . implode('</li><li>', $lines) . '</li></ul>',
        );
    }
}
