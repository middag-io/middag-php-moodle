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
    'the page of a first visit has the text as it was typed' => [
        'by' => ['u09'],
        ['src/Http/Inertia/MoodleInertiaBootstrap.php', 'self::mountMarkup(InertiaFactory::getAppId(), $appearance, $json, $component)', 'self::mountMarkup(InertiaFactory::getAppId(), $appearance, (string) json_encode($page), $component)'],
    ],
];
