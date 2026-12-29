<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

$string['pluginname'] = 'Cases';
$string['cases:view'] = 'See';
$string['cases:write'] = 'Write';
$string['cases:contractread'] = 'Read a contract';
$string['cases:contractwrite'] = 'Write a contract';
$string['cases:export'] = 'Take a document out';
$string['cases:auditread'] = 'Read the audit';
$string['cachedef_app'] = 'What the cases keep';
$string['cachedef_cases'] = 'What the cases of cache keep';
$string['cachedef_neighbour'] = 'What another plugin keeps';
$string['privacy:metadata'] = 'It keeps no personal data';

// The texts of the cases of language. One and many are the two sides of a bar.
$string['save'] = 'Save';
$string['undo'] = 'Undo';
$string['sent'] = '{$a->who} sent {$a->n} files';
$string['files'] = '{$a->n} file|{$a->n} files';
$string['hello'] = 'Hello, {$a->who}';
$string['file_too_big'] = 'The file is too big';
$string['bad'] = 'Until {$a->day}';
