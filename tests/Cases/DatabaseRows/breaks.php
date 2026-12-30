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
    'a repeated key is an error as any other' => [
        'by' => ['r03'],
        ['src/Database/Internal/DatabaseRefusal.php', 'return is_string($text) && preg_match(', 'return false && preg_match('],
    ],
    'the index of a table is never unique' => [
        'by' => ['r03'],
        ['src/Database/Schema/XmldbSchemaAdapter.php', '                    $index[\'unique\'] ?? false ? XMLDB_INDEX_UNIQUE : XMLDB_INDEX_NOTUNIQUE,', '                    XMLDB_INDEX_NOTUNIQUE,'],
    ],
];
