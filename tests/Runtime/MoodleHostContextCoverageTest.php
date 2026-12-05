<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime;

use Middag\Moodle\Runtime\MoodleHostContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Coverage complement for {@see MoodleHostContext}: the sibling
 * MoodleHostContextTest exercises the int/uninstalled asset-version paths and
 * the base-path resolution, leaving the non-empty *string* version branch of
 * resolveAssetVersion() uncovered. These tests close that branch (and its
 * neighbours) through the observable fromComponent() output, without a Moodle runtime.
 *
 * @internal
 */
#[CoversClass(MoodleHostContext::class)]
final class MoodleHostContextCoverageTest extends TestCase
{
    protected function setUp(): void
    {
        // Clear the config and registry globals per test.
        unset($GLOBALS['__middag_test_config'], $GLOBALS['__middag_test_component_dir']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_config'], $GLOBALS['__middag_test_component_dir']);
    }

    #[Test]
    public function fromComponentUsesANonEmptyStringPluginVersionVerbatim(): void
    {
        // A string version (as get_config can yield) is returned as-is — the
        // is_string() && !== '' branch, distinct from the int/float coercion.
        $GLOBALS['__middag_test_config']['version'] = '2024062200';

        self::assertSame('2024062200', MoodleHostContext::fromComponent('local_example')->assetVersion());
    }

    #[Test]
    public function fromComponentIgnoresAnEmptyStringVersionAndFallsBackToTheStableToken(): void
    {
        // is_string('') is true but the '' !== '' guard fails, so it must not be
        // returned verbatim; it degrades to the stable fallback token.
        $GLOBALS['__middag_test_config']['version'] = '';

        self::assertSame('0', MoodleHostContext::fromComponent('local_example')->assetVersion());
    }

    #[Test]
    public function fromComponentStringifiesAFloatPluginVersion(): void
    {
        // The is_float() side of the int/float coercion branch.
        $GLOBALS['__middag_test_config']['version'] = 1.5;

        self::assertSame('1.5', MoodleHostContext::fromComponent('local_example')->assetVersion());
    }
}
