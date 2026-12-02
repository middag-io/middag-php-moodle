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
 * The "Sibling libraries" row of the README states the constraints of
 * middag-io/framework and middag-io/ui that composer.json requires: changing
 * one without the other fails here.
 *
 * @internal
 */
#[CoversNothing]
final class ReadmeSiblingConstraintsTest extends TestCase
{
    #[Test]
    public function theSiblingRowStatesTheConstraintsOfComposerJson(): void
    {
        $root = dirname(__DIR__, 2);

        $composer = json_decode((string) file_get_contents($root . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        $require = $composer['require'] ?? [];
        self::assertIsArray($require);

        $readme = (string) file_get_contents($root . '/README.md');
        self::assertSame(1, preg_match('/^\| Sibling libraries \|(.+)\|$/m', $readme, $row), 'README.md has no "Sibling libraries" row');

        foreach (['middag-io/framework', 'middag-io/ui'] as $package) {
            self::assertArrayHasKey($package, $require, $package . ' is not required by composer.json');

            // The row names the package, then its constraint, in backticks.
            $stated = 1 === preg_match('/`' . preg_quote($package, '/') . '`\s+`([^`]+)`/', $row[1], $found) ? $found[1] : null;

            self::assertSame($require[$package], $stated, sprintf('README.md "Sibling libraries" row does not state %s %s', $package, $require[$package]));
        }
    }
}
