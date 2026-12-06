<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * The `db/access.php` example of MDL-016 item 4, taken from the ADR as
 * written, loads in a real Moodle (its `moodle_major_version()` and
 * `CAP_ALLOW`), and the entry it builds for `view` is the array the ADR shows.
 *
 * @internal
 */
#[CoversNothing]
final class AccessFileExampleTest extends MoodleSiteTestCase
{
    #[Test]
    public function theExampleBuildsTheArrayTheAdrShows(): void
    {
        [$file, $shown] = $this->exampleBlocks();

        $path = sys_get_temp_dir() . '/it-access-' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($path, $file);

        try {
            $capabilities = $this->load($path);
        } finally {
            unlink($path);
        }

        $expected = eval('return ' . rtrim(trim($shown), ';') . ';');

        self::assertSame(['local/example:view', 'local/example:manage'], array_keys($capabilities));
        self::assertSame($expected, $capabilities['local/example:view']);
    }

    /**
     * The two PHP blocks of item 4: the file and the array shown for `view`.
     *
     * @return array{0: string, 1: string}
     */
    private function exampleBlocks(): array
    {
        $adr = (string) file_get_contents(__DIR__ . '/../../docs/decisions/MDL-016-moodle-statics-generation.md');
        $item = substr($adr, (int) strpos($adr, '4. **Example, `db/access.php`.**'));
        $item = substr($item, 0, (int) strpos($item, "\n5. **"));

        self::assertSame(2, preg_match_all('/```php\n(.*?)\n\s*```/s', $item, $blocks));

        return [
            (string) preg_replace('/^ {3}/m', '', $blocks[1][0]),
            (string) preg_replace('/^ {3}/m', '', $blocks[1][1]),
        ];
    }

    /**
     * Include the file as Moodle's `load_capability_def()` does, and return its `$capabilities`.
     *
     * @return array<string, mixed>
     */
    private function load(string $path): array
    {
        $capabilities = [];

        include $path;

        return $capabilities;
    }
}
