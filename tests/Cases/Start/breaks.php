<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

return [
    'what another version prepared is used' => [
        'by' => ['a18'],
        ['src/Runtime/MoodleContainerCache.php', "'version' => \$this->version,", "'version' => '',"],
    ],
    'what was left out is not told' => [
        'by' => ['a22'],
        ['src/Runtime/Kernel.php', '            self::logLeftOut($container);', ''],
    ],
    'a plugin that started starts again' => [
        'by' => ['whatTheCompositionSaysAfterTheStartIsNotRead'],
        ['src/Runtime/Kernel.php', 'if (isset(self::$instances[$plugin])) {', 'if (false) {'],
    ],
];
