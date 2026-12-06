<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Support;

use InvalidArgumentException;
use Middag\Moodle\Support\SettingsSupport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

enum core_config: string
{
    case DebugMode = 'debugmode';
}

enum shop_config: string
{
    case SendNotice = 'sendnotice';
}

enum ShopConfig: string
{
    case SendNotice = 'sendnotice';
}

enum FrameworkConfig: string
{
    case DebugMode = 'debugmode';
}

enum sample_status: string
{
    case Active = 'active';
}

/**
 * @internal
 */
#[CoversClass(SettingsSupport::class)]
final class SettingsSupportTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['__middag_test_config'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_config']);
    }

    #[Test]
    public function testGetResolvesSnakeCaseEnumToCanonicalKey(): void
    {
        $GLOBALS['__middag_test_config']['mdglib_core_debugmode'] = '2';

        self::assertSame('2', SettingsSupport::get('local_example', core_config::DebugMode));
    }

    #[Test]
    public function testGetResolvesCrossExtensionSlug(): void
    {
        $GLOBALS['__middag_test_config']['mdglib_shop_sendnotice'] = '1';

        self::assertSame('1', SettingsSupport::get('local_example', shop_config::SendNotice));
    }

    #[Test]
    public function testGetNormalisesPascalCaseEnumToSnakeCaseSlug(): void
    {
        $GLOBALS['__middag_test_config']['mdglib_shop_sendnotice'] = '1';

        self::assertSame('1', SettingsSupport::get('local_example', ShopConfig::SendNotice));
    }

    #[Test]
    public function testPascalCaseFrameworkEnumResolvesItsOwnSlug(): void
    {
        // Regression for the P0-7 footgun: "FrameworkConfig" used to derive the
        // dead key mdglib_FrameworkConfig_debugmode and silently read false. The
        // resolver is value-free: "framework" maps onto its own slug.
        $GLOBALS['__middag_test_config']['mdglib_framework_debugmode'] = '2';

        self::assertSame('2', SettingsSupport::get('local_example', FrameworkConfig::DebugMode));
    }

    #[Test]
    public function testSetWritesTheCanonicalKey(): void
    {
        self::assertTrue(SettingsSupport::set('local_example', core_config::DebugMode, '1'));
        self::assertSame('1', $GLOBALS['__middag_test_config']['mdglib_core_debugmode']);
    }

    #[Test]
    public function testUnsetRemovesTheCanonicalKey(): void
    {
        $GLOBALS['__middag_test_config']['mdglib_core_debugmode'] = '1';

        self::assertTrue(SettingsSupport::unset('local_example', core_config::DebugMode));
        self::assertArrayNotHasKey('mdglib_core_debugmode', $GLOBALS['__middag_test_config']);
    }

    #[Test]
    public function testGetRejectsEnumOutsideTheNamingConvention(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('does not follow the {slug}_config naming convention');

        SettingsSupport::get('local_example', sample_status::Active);
    }

    #[Test]
    public function testSetRejectsEnumOutsideTheNamingConvention(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SettingsSupport::set('local_example', sample_status::Active, '1');
    }

    #[Test]
    public function testUnsetRejectsEnumOutsideTheNamingConvention(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SettingsSupport::unset('local_example', sample_status::Active);
    }
}
