<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime;

use core\component as core_component;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;
use Symfony\Component\Config\ConfigCache;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;

/**
 * Loads and dumps one plugin's compiled container.
 *
 * It is the only code that names the dump path, the dump class and the debug
 * flag. The key is the component, the plugin version on disk, the environment
 * and the debug flag, and nothing else. The dump lives under
 * `$CFG->localcachedir`, never in the plugin directory or `$CFG->cachedir`, so
 * each cluster node compiles its own and Moodle's purge removes it. The file
 * is written atomically with Moodle's permissions; with debug on it refreshes
 * when a source file changes, with debug off it is trusted until the version
 * changes or a purge.
 *
 * @api
 */
final readonly class MoodleContainerCache
{
    private const string DIRECTORY = 'middag/container';

    private string $version;

    private string $directory;

    /**
     * @param null|string $version   the plugin version on disk; read from its `version.php` when null
     * @param null|string $directory the cache root; `$CFG->localcachedir` when null
     */
    public function __construct(
        private string $component,
        private string $environment,
        private bool $debug,
        ?string $version = null,
        ?string $directory = null,
    ) {
        $this->version = $version ?? self::diskVersion($component);
        $this->directory = $directory === null
            ? $this->siteDirectory($component)
            : rtrim($directory, '/') . '/' . self::DIRECTORY . '/' . $component;
    }

    /**
     * The debug flag of the build: Moodle's developer debugging shown on the
     * page. True only when `debugdisplay` is on and `debugging('', DEBUG_DEVELOPER)`
     * is true, which holds for a `debug` level of `-1` or at least
     * `DEBUG_DEVELOPER` and for a user listed in `debugusers`. A site that
     * shows developer debugging already prints traces to that user, so the
     * `debug` member of a 5xx body adds nothing Moodle does not show.
     */
    public static function debug(): bool
    {
        global $CFG;

        return !empty($CFG->debugdisplay) && debugging('', DEBUG_DEVELOPER);
    }

    /**
     * The key of the dump: component, disk version, environment and debug flag.
     *
     * @return array{component: string, version: string, environment: string, debug: bool}
     */
    public function key(): array
    {
        return [
            'component' => $this->component,
            'version' => $this->version,
            'environment' => $this->environment,
            'debug' => $this->debug,
        ];
    }

    /** The class name of the dumped container. */
    public function className(): string
    {
        return 'MiddagContainer_' . substr(hash('sha256', serialize($this->key())), 0, 24);
    }

    /** The absolute path of the dump file. */
    public function path(): string
    {
        return $this->directory . '/' . $this->className() . '.php';
    }

    /**
     * Instantiate the dumped container, or null when there is no fresh dump.
     */
    public function load(): ?ContainerInterface
    {
        $cache = new ConfigCache($this->path(), $this->debug);

        if (!$cache->isFresh()) {
            return null;
        }

        $class = $this->className();

        if (!class_exists($class, false)) {
            require_once $this->path();
        }

        if (!class_exists($class, false)) {
            return null;
        }

        $container = new $class();

        return $container instanceof ContainerInterface ? $container : null;
    }

    /**
     * Dump the compiled builder. An unwritable directory fails the boot.
     */
    public function dump(ContainerBuilder $builder): void
    {
        $this->ensureDirectory();

        $code = (new PhpDumper($builder))->dump(['class' => $this->className()]);

        if (!\is_string($code)) {
            throw new RuntimeException(sprintf('The container of %s dumped more than one file.', $this->component));
        }

        (new ConfigCache($this->path(), $this->debug))->write($code, $builder->getResources());

        @chmod($this->path(), $this->filePermissions());
    }

    /**
     * Read `$plugin->version` from the component's `version.php` on disk.
     */
    public static function diskVersion(string $component): string
    {
        $directory = class_exists(core_component::class) ? core_component::get_component_directory($component) : '';
        $file = $directory === '' ? '' : $directory . '/version.php';

        if ($file === '' || !is_file($file)) {
            throw new MoodleConfigurationException(sprintf('The component %s has no version.php on disk.', $component));
        }

        $version = (static function (string $file): mixed {
            $plugin = new stdClass();

            include $file;

            return $plugin->version ?? null;
        })($file);

        if (!\is_int($version) && !\is_string($version) && !\is_float($version)) {
            throw new MoodleConfigurationException(sprintf('The version.php of %s sets no $plugin->version.', $component));
        }

        $version = (string) $version;

        if ($version === '') {
            throw new MoodleConfigurationException(sprintf('The version.php of %s sets an empty $plugin->version.', $component));
        }

        return $version;
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, $this->directoryPermissions(), true) && !is_dir($this->directory)) {
            throw new RuntimeException(sprintf('Cannot create the container cache directory of %s under the local cache directory.', $this->component));
        }

        if (!is_writable($this->directory)) {
            throw new RuntimeException(sprintf('The container cache directory of %s is not writable.', $this->component));
        }
    }

    /**
     * The dump directory under the site's local cache directory, through
     * Moodle's `make_localcache_directory()` when it is loaded: the first call
     * of a request applies a purge another node made since this node's last
     * one (`$CFG->localcachedirpurged`). Applied here, before the dump is read
     * or written, it never removes a dump this request has just written.
     */
    private function siteDirectory(string $component): string
    {
        $relative = self::DIRECTORY . '/' . $component;

        if (\function_exists('make_localcache_directory')) {
            $made = make_localcache_directory($relative, false);

            if (\is_string($made) && $made !== '') {
                return rtrim($made, '/');
            }
        }

        return rtrim($this->localCacheDirectory(), '/') . '/' . $relative;
    }

    private function localCacheDirectory(): string
    {
        global $CFG;

        if (!isset($CFG->localcachedir) || !\is_string($CFG->localcachedir) || $CFG->localcachedir === '') {
            throw new MoodleConfigurationException('Moodle has no $CFG->localcachedir for the container dump.');
        }

        return $CFG->localcachedir;
    }

    private function directoryPermissions(): int
    {
        global $CFG;

        return isset($CFG->directorypermissions) ? (int) $CFG->directorypermissions : 0o777;
    }

    private function filePermissions(): int
    {
        global $CFG;

        return isset($CFG->filepermissions) ? (int) $CFG->filepermissions : 0o666;
    }
}
