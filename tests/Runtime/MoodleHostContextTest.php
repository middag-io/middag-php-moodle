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

use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Moodle\Runtime\MoodleHostContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(MoodleHostContext::class)]
final class MoodleHostContextTest extends TestCase
{
    protected function setUp(): void
    {
        unset($GLOBALS['__middag_test_config'], $GLOBALS['__middag_test_component_dir']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_config'], $GLOBALS['__middag_test_component_dir']);
    }

    // ── DTO accessors (explicit values) ──────────────────────────────────────

    #[Test]
    public function implementsTheFrameworkContract(): void
    {
        self::assertInstanceOf(
            HostComponentContextInterface::class,
            new MoodleHostContext('local_example', '2024010100'),
        );
    }

    #[Test]
    public function exposesTheConfiguredValues(): void
    {
        $context = new MoodleHostContext('local_example', '2024010100', '/var/www/moodle/local/example');

        self::assertSame('local_example', $context->componentName());
        self::assertSame('2024010100', $context->assetVersion());
        self::assertSame('/var/www/moodle/local/example', $context->basePath());
    }

    #[Test]
    public function basePathDefaultsToNull(): void
    {
        self::assertNull((new MoodleHostContext('local_example', '2024010100'))->basePath());
    }

    // ── fromComponent() factory (live Moodle environment) ──────────────────────────

    #[Test]
    public function fromComponentKeepsTheGivenComponent(): void
    {
        self::assertSame('local_example', MoodleHostContext::fromComponent('local_example')->componentName());
    }

    #[Test]
    public function fromComponentReadsAssetVersionFromTheInstalledPluginVersion(): void
    {
        $GLOBALS['__middag_test_config']['version'] = 2024062200;

        self::assertSame('2024062200', MoodleHostContext::fromComponent('local_example')->assetVersion());
    }

    #[Test]
    public function fromComponentFallsBackToAStableAssetVersionWhenUninstalled(): void
    {
        // No version config set → degrade to the stable fallback, never throw.
        self::assertSame('0', MoodleHostContext::fromComponent('local_example')->assetVersion());
    }

    #[Test]
    public function fromComponentReadsBasePathFromCoreComponent(): void
    {
        $GLOBALS['__middag_test_component_dir'] = '/var/www/moodle/local/example';

        self::assertSame('/var/www/moodle/local/example', MoodleHostContext::fromComponent('local_example')->basePath());
    }

    #[Test]
    public function fromComponentDegradesBasePathToNullWhenCoreComponentCannotResolveIt(): void
    {
        // core\component returns null for an unknown/uninstalled component.
        self::assertNull(MoodleHostContext::fromComponent('local_example')->basePath());
    }

    // ── boot wiring round-trip ────────────────────────────────────────────────
}
