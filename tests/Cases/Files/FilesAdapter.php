<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Files;

use Middag\Framework\Tests\Cases\Files\FilesAdapter as InTheFramework;
use Middag\Moodle\Filesystem\MoodledataFilesystem;
use ReflectionMethod;

/**
 * The files of the framework, over the store of this library. A step that says
 * what the store may do without makes a store of its own, as a plugin does.
 */
final readonly class FilesAdapter
{
    /** The folder of the store, inside the one of the data. */
    public const string FOLDER = 'var/storage';

    private InTheFramework $files;

    /** @param array<string, mixed> $suite */
    public function __construct(array $suite, private string $folder)
    {
        $this->files = new InTheFramework($suite, $folder);
    }

    /**
     * @param array{0: array<string, mixed>} $arguments
     *
     * @return array<string, mixed>
     */
    public function __call(string $operation, array $arguments): array
    {
        return $this->files->{$operation}(...$arguments);
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function write(array $step): array
    {
        $accepts = $step['accepts_risk'] ?? false;
        $store = new MoodledataFilesystem(self::FOLDER, $this->folder, acceptNotWhole: $accepts, acceptNotInOneStep: $accepts);
        // The disk of the case, and the words of the cases for what the library throws.
        $answer = (new ReflectionMethod($this->files, 'attempt'))->invoke($this->files, $step, static fn () => $store->write($step['path'], $step['body'], $step['replace'] ?? false));

        return $answer === [] ? ['written' => true] : $answer;
    }
}
