<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Architecture;

use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Support\DiBridgeSupport;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The adapter's static state is the closed list of boot slots, each reset
 * by its seam: the kernel slots (Kernel::resetAll()) and the DI export
 * registry (DiBridgeSupport::reset()). A new static property fails here
 * until it joins the list with its reset seam.
 *
 * @internal
 */
#[CoversNothing]
final class MoodleStaticSurfaceListTest extends TestCase
{
    use SourceFiles;

    /** The closed list: class => static properties. */
    private const array BOOT_SLOTS = [
        Kernel::class => ['booting', 'components', 'failedBoots', 'instances', 'servingProduct', 'shutdownGuardRegistered'],
        DiBridgeSupport::class => ['exportedIds', 'exports'],
    ];

    #[Test]
    public function theStaticStateIsTheClosedListOfBootSlots(): void
    {
        $found = [];

        foreach (self::declaredClasses() as $path => $class) {
            if (!$this->isRuntimeSlotOwner($class)) {
                continue;
            }

            preg_match_all('/\b(?:private|protected|public)\s+static\s+(?:readonly\s+)?(?:\??[\w\|]+\s+)?\$(\w+)/', self::codeOnly(self::sources()[$path]), $matches);

            if ($matches[1] !== []) {
                $names = $matches[1];
                sort($names);
                $found[$class] = $names;
            }
        }

        ksort($found);

        self::assertSame(self::BOOT_SLOTS, $found);
    }

    /**
     * Only the boot and wiring layers keep process state; the value caches of
     * the Moodle helper classes are request caches outside this list.
     */
    private function isRuntimeSlotOwner(string $class): bool
    {
        return str_starts_with($class, 'Middag\Moodle\Runtime\\')
            || str_starts_with($class, 'Middag\Moodle\Config\\')
            || $class === DiBridgeSupport::class;
    }
}
