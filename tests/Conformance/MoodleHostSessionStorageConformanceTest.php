<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Conformance;

use core\session\manager;
use Middag\Framework\Http\Session\Conformance\HostSessionStorageConformanceTestCase;
use Middag\Framework\Http\Session\HostSessionStorage;
use Middag\Moodle\Http\Session\MoodleHostSessionState;
use Middag\Moodle\Http\Session\MoodleSessionStorage;
use Middag\Moodle\Tests\Http\Session\Fixture\MoodleSessionGlobals;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The Moodle storage runs the framework's host session kit over a Moodle
 * session: an open session keeps what is written in `$_SESSION`, a session
 * Moodle closed refuses reads and writes, and the id is Moodle's.
 *
 * @internal
 */
#[CoversClass(MoodleSessionStorage::class)]
#[CoversClass(MoodleHostSessionState::class)]
final class MoodleHostSessionStorageConformanceTest extends HostSessionStorageConformanceTestCase
{
    use MoodleSessionGlobals;

    protected function setUp(): void
    {
        $this->openMoodleSession();
    }

    protected function tearDown(): void
    {
        $this->restoreMoodleSession();
    }

    protected function createStorage(): HostSessionStorage
    {
        return self::storage();
    }

    protected function closeHostSession(HostSessionStorage $storage): void
    {
        manager::write_close();
    }

    protected function persistedAttribute(HostSessionStorage $storage, string $name): mixed
    {
        // The kit's HostSession uses Symfony's default attribute bag key.
        $attributes = $_SESSION['_sf2_attributes'] ?? [];

        return \is_array($attributes) ? ($attributes[$name] ?? null) : null;
    }
}
