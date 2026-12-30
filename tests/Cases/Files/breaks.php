<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

$store = 'src/Filesystem/MoodledataFilesystem.php';

return [
    'a taken path is written over' => [
        'by' => ['f08', 'f34'],
        [$store, '$this->inner->write($path, $contents, $replace, $sha256);', '$this->inner->write($path, $contents, true, $sha256);'],
    ],
    'nobody can ask to write over a path' => [
        'by' => ['f35'],
        [$store, '$this->inner->write($path, $contents, $replace, $sha256);', '$this->inner->write($path, $contents, false, $sha256);'],
    ],
    'the digest that the sender says is not given to the store' => [
        'by' => ['f06'],
        [$store, '$this->inner->write($path, $contents, $replace, $sha256);', '$this->inner->write($path, $contents, $replace);'],
    ],
    'what was written is not compared' => [
        'by' => ['f05'],
        [$store, 'bool $compareAfterWrite = true', 'bool $compareAfterWrite = false'],
    ],
    'every risk of the disk is accepted' => [
        'by' => ['f37', 'f38', 'f40'],
        [$store, 'new LocalFilesystem($root, $acceptNotWhole, $acceptNotInOneStep, ', 'new LocalFilesystem($root, true, true, '],
    ],
    'no risk of the disk can be accepted' => [
        'by' => ['f37', 'f38'],
        [$store, 'new LocalFilesystem($root, $acceptNotWhole, $acceptNotInOneStep, ', 'new LocalFilesystem($root, false, false, '],
    ],
];
