<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

return [
    'the page does not have the version of the file that was built' => [
        'by' => ['k08'],
        ['src/Http/Inertia/MoodleInertiaBootstrap.php', "'/amd/build/inertia_app.min.js',", "'/amd/build/other.min.js',"],
    ],
];
