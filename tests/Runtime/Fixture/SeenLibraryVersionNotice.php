<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use Middag\Framework\Kernel\Version\LibraryVersionMismatch;
use Middag\Framework\Kernel\Version\LibraryVersionNoticeInterface;

/**
 * A notice that has seen every result already, so the guard of a fixture
 * product logs nothing: the fixture product has no `vendor/` of its own.
 */
final class SeenLibraryVersionNotice implements LibraryVersionNoticeInterface
{
    /** @var list<LibraryVersionMismatch> */
    public static array $notified = [];

    public function notify(LibraryVersionMismatch $mismatch): bool
    {
        self::$notified[] = $mismatch;

        return false;
    }
}
