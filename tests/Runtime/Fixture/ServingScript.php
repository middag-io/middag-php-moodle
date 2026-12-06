<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

/**
 * A Moodle tree on disk for the serving-product tests: a `local` plugin type
 * with real plugin directories, so the entry script a request runs belongs to
 * the deepest plugin directory that contains it. A test registers plugins and
 * points `$_SERVER['SCRIPT_FILENAME']` at one of their scripts.
 *
 * @internal
 */
final class ServingScript
{
    public readonly string $root;

    /** @var array<string, string> plugin name to directory, in the `local` type */
    private array $plugins = [];

    public function __construct()
    {
        $this->root = sys_get_temp_dir() . '/mfm-serving-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/local', 0o777, true);
        mkdir($this->root . '/public');
        touch($this->root . '/public/r.php');
        touch($this->root . '/public/index.php');
    }

    /**
     * Register a plugin directory of the `local` type and give it an `index.php`.
     */
    public function plugin(string $name, ?string $directory = null): string
    {
        $directory ??= $this->root . '/local/' . $name;

        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }

        touch($directory . '/index.php');
        $this->plugins[$name] = $directory;
        $this->publish();

        return $directory;
    }

    /**
     * Run as the given script: the Moodle plugin registry answers with the
     * plugins registered so far, and `$_SERVER` names the script.
     */
    public function run(string $script): void
    {
        global $CFG;

        $CFG->dirroot = $this->root . '/public';
        $_SERVER['SCRIPT_FILENAME'] = $script;
        $this->publish();
    }

    public function router(): string
    {
        return $this->root . '/public/r.php';
    }

    public function remove(): void
    {
        unset($GLOBALS['__middag_test_plugin_types'], $GLOBALS['__middag_test_plugin_list']);
        self::delete($this->root);
    }

    private function publish(): void
    {
        $GLOBALS['__middag_test_plugin_types'] = ['local' => $this->root . '/local'];
        $GLOBALS['__middag_test_plugin_list'] = ['local' => $this->plugins];
    }

    private static function delete(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }

        foreach (glob($path . '/{,.}[!.]*', GLOB_BRACE) ?: [] as $child) {
            self::delete($child);
        }

        @rmdir($path);
    }
}
