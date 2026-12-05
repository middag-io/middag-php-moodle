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

use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Runtime\MoodleContainerCache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * The dump key is the component, the plugin version on disk, the environment
 * and the debug flag, and nothing else.
 *
 * @internal
 */
#[CoversClass(MoodleContainerCache::class)]
final class ContainerDumpKeyTest extends TestCase
{
    private string $plugin;

    private mixed $saved = null;

    protected function setUp(): void
    {
        global $CFG;
        $this->saved = $CFG ?? null;
        $CFG = new stdClass();
        $CFG->wwwroot = 'https://one.example';

        $this->plugin = sys_get_temp_dir() . '/middag-plugin-' . bin2hex(random_bytes(6));
        mkdir($this->plugin);
        $GLOBALS['__middag_test_component_dir'] = $this->plugin;
    }

    protected function tearDown(): void
    {
        global $CFG;
        $CFG = $this->saved;
        unset($GLOBALS['__middag_test_component_dir'], $GLOBALS['__middag_test_config']);
        exec('rm -rf ' . escapeshellarg($this->plugin));
    }

    #[Test]
    public function theVersionChangesTheKey(): void
    {
        self::assertNotSame($this->cache(version: '2026120500')->className(), $this->cache(version: '2026120501')->className());
    }

    #[Test]
    public function theEnvironmentChangesTheKey(): void
    {
        self::assertNotSame($this->cache(environment: 'prod')->className(), $this->cache(environment: 'dev')->className());
    }

    #[Test]
    public function theDebugFlagChangesTheKey(): void
    {
        self::assertNotSame($this->cache(debug: false)->className(), $this->cache(debug: true)->className());
    }

    #[Test]
    public function nothingElseChangesTheKey(): void
    {
        global $CFG;

        $before = $this->cache();
        $CFG->wwwroot = 'https://two.example';
        $CFG->debugdisplay = 1;

        $after = $this->cache();

        self::assertSame(['component', 'version', 'environment', 'debug'], array_keys($before->key()));
        self::assertSame($before->className(), $after->className());
        self::assertSame($before->path(), $after->path());
        self::assertNotSame($before->className(), $this->cache(component: 'local_other')->className());
    }

    #[Test]
    public function theDiskVersionIsTheKeyDuringAnUpgrade(): void
    {
        // The site still stores the old version; the disk already has the new one.
        $GLOBALS['__middag_test_config'] = ['version' => '2026010100'];
        file_put_contents($this->plugin . '/version.php', '<?php $plugin->version = 2026120500;');

        $cache = new MoodleContainerCache('local_example', 'prod', false, directory: '/tmp');

        self::assertSame('2026120500', $cache->key()['version']);
    }

    #[Test]
    public function anInstallHasANonEmptyVersion(): void
    {
        file_put_contents($this->plugin . '/version.php', '<?php $plugin->version = 2026120500;');
        self::assertSame('2026120500', MoodleContainerCache::diskVersion('local_example'));

        file_put_contents($this->plugin . '/version.php', '<?php $plugin->version = "";');
        $this->expectException(MoodleConfigurationException::class);
        MoodleContainerCache::diskVersion('local_example');
    }

    private function cache(
        string $component = 'local_example',
        string $version = '2026120500',
        string $environment = 'prod',
        bool $debug = false,
    ): MoodleContainerCache {
        return new MoodleContainerCache($component, $environment, $debug, $version, '/tmp/localcache');
    }
}
