<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Files;

use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Moodle\Filesystem\MoodledataFilesystem;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** @internal */
final class FilesCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'files';
    }

    protected static function known(): array
    {
        return self::ofTheFramework('f02', 'f23');
    }

    /** The store of a plugin, in the folder of the data of the site. Here that folder is the one of the case. */
    protected function adjust(ContainerBuilder $builder, string $projectDir): void
    {
        $builder->register(FilesystemInterface::class, MoodledataFilesystem::class)->setArguments([FilesAdapter::FOLDER, $projectDir]);
    }

    protected function adapter(array $suite, array $case, string $path): FilesAdapter
    {
        return new FilesAdapter($suite, $this->project->directory);
    }
}
