<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Ports;

use Middag\Framework\Filesystem\Conformance\FilesystemConformanceTestCase;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Moodle\Filesystem\MoodledataFilesystem;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The framework's filesystem kit against the site's real dataroot.
 *
 * @internal
 */
#[CoversClass(MoodledataFilesystem::class)]
final class MoodledataFilesystemPortTest extends FilesystemConformanceTestCase
{
    protected function createFilesystem(): FilesystemInterface
    {
        return new MoodledataFilesystem('middag-port-kit');
    }
}
