<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Domain\Platform;

use core\check\result;
use Middag\Moodle\Domain\Platform\PlatformService;
use Middag\Moodle\Domain\Platform\PluginDto;
use Middag\Moodle\Support\PluginSupport;
use Middag\Moodle\Support\VersionSupport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * A \core\check\result-shaped double returned by the check fixture below.
 *
 * @internal
 */
final readonly class PlatformServiceResultFixture
{
    public function get_status(): string
    {
        return result::OK;
    }

    public function get_summary(): string
    {
        return 'all good';
    }

    public function get_details(): string
    {
        return 'nothing to report';
    }
}

/**
 * A \core\check\check-shaped double the runCheck() delegation instantiates.
 *
 * @internal
 */
final class PlatformServiceCheckFixture
{
    public function get_id(): string
    {
        return 'platform_ok';
    }

    public function get_name(): string
    {
        return 'Platform OK';
    }

    public function get_result(): PlatformServiceResultFixture
    {
        return new PlatformServiceResultFixture();
    }

    public function get_action_link(): ?object
    {
        return null;
    }
}

/**
 * A check double whose result resolution throws, driving CheckSupport's catch
 * so PlatformService::runCheck() returns null via the delegate.
 *
 * @internal
 */
final class PlatformServiceThrowingCheckFixture
{
    public function get_id(): string
    {
        return 'boom';
    }

    public function get_name(): string
    {
        return 'Boom';
    }

    public function get_result(): PlatformServiceResultFixture
    {
        throw new RuntimeException('check failed');
    }
}

/**
 * PlatformService composes VersionSupport (static, $CFG-driven), CheckSupport
 * (static) and an injected PluginSupport. The version helpers are made
 * deterministic by driving $CFG (branch 405 -> "4.5.0") and resetting
 * VersionSupport's private static cache in setUp/tearDown; PluginSupport is a
 * real instance driven by the plugin registry test globals so getPluginInfo()'s
 * exists / not-exists branches are exercised; runCheck() is covered against a real CheckSupport via check
 * fixtures.
 *
 * @internal
 */
#[CoversClass(PlatformService::class)]
final class PlatformServiceCoverageTest extends TestCase
{
    private mixed $prevCfg;

    protected function setUp(): void
    {
        $this->prevCfg = $GLOBALS['CFG'] ?? null;

        // Running version: branch 405 -> "4.5.0".
        $GLOBALS['CFG'] = (object) [
            'branch' => '405',
            'version' => 2024100100,
            'release' => '4.5+ (Build: 20241001)',
        ];

        unset($GLOBALS['__middag_test_plugin_list'], $GLOBALS['__middag_test_plugin_info']);

        $this->resetVersionCache();
    }

    protected function tearDown(): void
    {
        $GLOBALS['CFG'] = $this->prevCfg;

        unset($GLOBALS['__middag_test_plugin_list'], $GLOBALS['__middag_test_plugin_info']);

        $this->resetVersionCache();
    }

    #[Test]
    public function testVersionDelegatesToVersionSupport(): void
    {
        $service = new PlatformService(new PluginSupport());

        self::assertSame(VersionSupport::versionSemver(), $service->version());
        self::assertSame('4.5.0', $service->version());
    }

    #[Test]
    public function testBranchDelegatesToVersionSupport(): void
    {
        $service = new PlatformService(new PluginSupport());

        self::assertSame(405, $service->branch());
    }

    #[Test]
    public function testAtLeastDelegatesToVersionSupport(): void
    {
        $service = new PlatformService(new PluginSupport());

        self::assertTrue($service->atLeast('4.0'));
        self::assertFalse($service->atLeast('9.0'));
    }

    #[Test]
    public function testBetweenDelegatesToVersionSupport(): void
    {
        $service = new PlatformService(new PluginSupport());

        self::assertTrue($service->between('4.0', '5.0'));
        self::assertFalse($service->between('4.0', '4.4'));
    }

    #[Test]
    public function testSupportsDelegatesToVersionSupport(): void
    {
        $service = new PlatformService(new PluginSupport());

        self::assertTrue($service->supports('feat', ['feat' => ['since' => '4.0']]));
        self::assertFalse($service->supports('missing', []));
    }

    #[Test]
    public function testAssertMinPassesWhenTheVersionIsMet(): void
    {
        $service = new PlatformService(new PluginSupport());

        $thrown = false;

        try {
            $service->assertMin('4.0');
        } catch (RuntimeException) {
            $thrown = true;
        }

        self::assertFalse($thrown);
    }

    #[Test]
    public function testAssertMinThrowsWithACustomMessage(): void
    {
        $service = new PlatformService(new PluginSupport());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('needs newer moodle');

        $service->assertMin('9.0', 'needs newer moodle');
    }

    #[Test]
    public function testGetPluginInfoReturnsNullWhenThePluginDoesNotExist(): void
    {
        // No plugin info is registered: reaching getPluginInfo() would throw,
        // so a null result proves the absent plugin short-circuits first.
        $GLOBALS['__middag_test_plugin_list'] = ['local' => []];

        $service = new PlatformService(new PluginSupport());

        self::assertNull($service->getPluginInfo('local', 'ghost'));
    }

    #[Test]
    public function testGetPluginInfoReturnsTheDtoWhenThePluginExists(): void
    {
        $expected = new PluginDto(
            type: 'local',
            name: 'middag',
            component: 'local_middag',
            rootdir: '/var/www/local/middag',
            displayname: 'MIDDAG',
            source: 'extension',
            versiondisk: 2024010100,
            versiondb: 2024010100,
            versionrequires: 2022010100,
            dependencies: null,
            enabled: true,
            release: '1.0.0',
            supported: null,
            incompatible: null,
            status: 'uptodate',
        );

        $GLOBALS['__middag_test_plugin_list'] = ['local' => ['middag' => '/var/www/local/middag']];
        $GLOBALS['__middag_test_plugin_info'] = ['local_middag' => new class {
            public string $rootdir = '/var/www/local/middag';

            public string $displayname = 'MIDDAG';

            public string $source = 'extension';

            public int $versiondisk = 2024010100;

            public int $versiondb = 2024010100;

            public int $versionrequires = 2022010100;

            public string $release = '1.0.0';

            public function is_enabled(): bool
            {
                return true;
            }

            public function get_status(): string
            {
                return 'uptodate';
            }
        }];

        $service = new PlatformService(new PluginSupport());

        self::assertEquals($expected, $service->getPluginInfo('local', 'middag'));
    }

    #[Test]
    public function testPluginExistsDelegatesToPluginSupport(): void
    {
        $GLOBALS['__middag_test_plugin_list'] = ['local' => ['middag' => '/var/www/local/middag']];

        $service = new PlatformService(new PluginSupport());

        self::assertTrue($service->pluginExists('local', 'middag'));
        self::assertFalse($service->pluginExists('local', 'ghost'));
    }

    #[Test]
    public function testRunCheckDelegatesToCheckSupport(): void
    {
        $service = new PlatformService(new PluginSupport());

        $result = $service->runCheck(PlatformServiceCheckFixture::class);

        self::assertIsArray($result);
        self::assertSame('platform_ok', $result['id']);
        self::assertSame('Platform OK', $result['name']);
        self::assertSame('ok', $result['status']);
        self::assertSame('all good', $result['summary']);
    }

    #[Test]
    public function testRunCheckReturnsNullWhenTheCheckFails(): void
    {
        $service = new PlatformService(new PluginSupport());

        self::assertNull($service->runCheck(PlatformServiceThrowingCheckFixture::class));
    }

    private function resetVersionCache(): void
    {
        $reflection = new ReflectionClass(VersionSupport::class);
        $reflection->getProperty('bootstrapped')->setValue(null, false);
        $reflection->getProperty('semantic')->setValue(null, '');
        $reflection->getProperty('branch')->setValue(null, 0);
        $reflection->getProperty('build')->setValue(null, 0);
    }
}
