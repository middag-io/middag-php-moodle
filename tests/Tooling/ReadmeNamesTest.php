<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Tooling;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every `Middag\Moodle\...` or `Middag\Framework\...` name in backticks, and
 * every `use Middag\...;` line of a code block in README.md, must resolve to a
 * class, interface, trait or enum. A renamed or removed type fails here
 * instead of leaving the README pointing at nothing.
 *
 * @internal
 */
#[CoversNothing]
final class ReadmeNamesTest extends TestCase
{
    #[Test]
    public function everyNameInTheReadmeResolves(): void
    {
        $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/README.md');
        $names = $this->namesIn($readme);

        self::assertNotEmpty($names, 'no Middag name found in README.md: the scan is broken');

        $unresolved = array_values(array_filter($names, static fn (string $name): bool => !class_exists($name)
            && !interface_exists($name)
            && !trait_exists($name)
            && !enum_exists($name)));

        self::assertSame([], $unresolved, 'README.md names that resolve to no class, interface, trait or enum');
    }

    /**
     * @return list<string>
     */
    private function namesIn(string $readme): array
    {
        $names = [];

        // Fully-qualified names in inline code. A trailing `::member`, `()` or
        // `::class` is not part of the name.
        if (false !== preg_match_all('/`\\\?(Middag\\\(?:Moodle|Framework)\\\[A-Za-z0-9_\\\]+)(?:::[^`]*|\(\))?`/', $readme, $inline)) {
            array_push($names, ...$inline[1]);
        }

        // `use` imports inside fenced code blocks.
        if (false !== preg_match_all('/```.*?\n(.*?)```/s', $readme, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (false !== preg_match_all('/^\s*use\s+(Middag\\\[A-Za-z0-9_\\\]+)(?:\s+as\s+\w+)?;/m', $block, $uses)) {
                    array_push($names, ...$uses[1]);
                }
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }
}
