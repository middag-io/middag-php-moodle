<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

$resolver = 'src/Config/MoodleConfigResolver.php';

return [
    'what the screen saved is not read' => [
        [$resolver, 'return [ConfigSource::Screen, $name, (string) $value];', 'continue;'],
    ],
    'an empty value is never an answer' => [
        'by' => ['s12', 's14'],
        [$resolver, "isset(\$forced[\$name]) && (\$allowEmpty || (string) \$forced[\$name] !== '')", "isset(\$forced[\$name]) && (string) \$forced[\$name] !== ''"],
        [$resolver, "(\$allowEmpty || \$value !== '')", "\$value !== ''"],
    ],
    'a blank is an answer in any setting' => [
        'by' => ['s32'],
        [$resolver, "(\$allowEmpty || \$value !== '')", 'true'],
    ],
    'zero is read as absent' => [
        'by' => ['s15'],
        [$resolver, "(\$allowEmpty || \$value !== '')", '($allowEmpty || !empty($value))'],
    ],
    'what the screen saved is not remembered' => [
        'by' => ['whatConfigPhpFixesWinsAndTheScreenIsRemembered'],
        [$resolver, '$overridden[] = ConfigSource::Screen;', ''],
    ],
];
