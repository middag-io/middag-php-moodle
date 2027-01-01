<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

$capabilities = [
    'local/cases:view' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => ['manager' => CAP_ALLOW],
    ],
    'local/cases:write' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => ['manager' => CAP_ALLOW],
    ],
    // The ones of the cases of access: nobody has them until a case gives them.
    'local/cases:contractread' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
    ],
    'local/cases:contractwrite' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
    ],
    // The one that a new version of the plugin brings, with the usual role that receives it.
    'local/cases:export' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => ['editingteacher' => CAP_ALLOW],
    ],
    'local/cases:auditread' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
    ],
];
