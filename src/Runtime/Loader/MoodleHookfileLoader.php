<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime\Loader;

use Middag\Framework\Exception\MiddagInfrastructureException;
use Middag\Framework\Kernel\Loader\HookfileLoader;
use PhpToken;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Moodle-specific hookfile discovery.
 *
 * Hookfiles are PHP scripts loaded at boot to register signal subscriptions,
 * extend services, or otherwise inject behavior into the host plugin's runtime
 * without packaging a full module. One host plugin per site; other plugins
 * contribute through the host's `extend_<component>_hookfiles` callback (source
 * 4 below). Four discovery sources, in load order:
 *
 *   1. `$CFG->dataroot/{hookfileName}`               — site-local overrides,
 *      only when turned on (see below)
 *   2. `$CFG->dirroot/local/{hookfileName}`          — repo-wide hooks
 *   3. `$CFG->dirroot/theme/{active}/{hookfileName}` — active theme hooks
 *   4. Plugins implementing `{plugin}_extend_{prefix}_hookfiles()` in their
 *      lib.php, where `{plugin}` is the contributing plugin's frankenstyle
 *      name and `{prefix}` is the consumer's prefix; the function returns a
 *      list of absolute paths. For the prefix `local_example`, the plugin
 *      `local_other` implements `local_other_extend_local_example_hookfiles()`.
 *
 * Source order matters: later sources can override behavior registered by
 * earlier ones because the bus reflects last-wins semantics for re-registered
 * keys. Plugin contributions are last so they can patch site/local/theme.
 *
 * The site's own process writes in `$CFG->dataroot`, so the file there runs
 * only when the setting `dataroot_hookfiles` of the component `$hookPrefix` is
 * `1`. `dataroot_hash_{file name without .php}` may say its SHA-256, and then
 * another content does not run. Both are read on every request, and
 * `$CFG->forced_plugin_settings` wins. What was checked is what runs. A file
 * that it includes itself is not checked. The other three places are as they
 * were; never have one of them point to a folder that receives uploads.
 *
 * Cache invalidation: per-request, the base class memoizes discover() output.
 * For cross-request MUC caching, callers should wrap discover() externally
 * because the cache lifetime is tied to the request, not the loader instance.
 *
 * @api
 */
final class MoodleHookfileLoader extends HookfileLoader
{
    /**
     * @param string $hookPrefix   frankenstyle prefix used to derive the plugin
     *                             extension callback name (`extend_{prefix}_hookfiles`, which
     *                             Moodle looks up as `{plugin}_extend_{prefix}_hookfiles`),
     *                             usually the plugin's component
     * @param string $hookfileName file name looked up in the dataroot, in `local/` and in the
     *                             active theme; the same default as the WordPress adapter
     */
    public function __construct(
        private readonly string $hookPrefix,
        private readonly LoggerInterface $log = new NullLogger(),
        private readonly string $hookfileName = 'middaglib_hooks.php',
    ) {
        parent::__construct($log);
    }

    /**
     * Check a discovered file and run it with the variables of `$scope`, every
     * time it is called: for a file that answers to whoever includes it, such
     * as one of routes. A file below the data folder runs only when it is
     * approved. What it throws reaches the caller.
     *
     * @param array<string, mixed> $scope
     *
     * @return bool false when the file may not run
     */
    public function run(string $path, array $scope = []): bool
    {
        $include = static function (string $__path, ?string $__code, array $__scope): void {
            extract($__scope, EXTR_SKIP);

            if ($__code === null) {
                require $__path;
            } else {
                eval($__code);
            }
        };

        if (!$this->inDataroot($path)) {
            if (!$this->isReadableFile($path)) {
                return false;
            }

            $include($path, null, $scope);

            return true;
        }

        $file = MoodleDatarootCode::inspect($this->hookPrefix, $path);

        if (!$file->mayRun()) {
            return false;
        }

        $include($path, $this->checkedCode($file->content, $path), $scope);

        return true;
    }

    protected function includeHookfile(string $path): void
    {
        if ($this->isReadableFile($path) && !$this->inDataroot($path)) {
            parent::includeHookfile($path);

            return;
        }

        if (!$this->run($path)) {
            throw new MiddagInfrastructureException('The file is not readable, or is in the data folder and not approved.');
        }
    }

    /**
     * @return string[] absolute, readable hookfile paths
     */
    protected function discoverPaths(): array
    {
        global $CFG;

        $paths = [];

        if (isset($CFG->dataroot) && is_string($CFG->dataroot)) {
            $this->addApproved($paths, $CFG->dataroot . '/' . $this->hookfileName);
        }

        if (isset($CFG->dirroot) && is_string($CFG->dirroot)) {
            $this->maybeAdd($paths, $CFG->dirroot . '/local/' . $this->hookfileName);

            if (isset($CFG->theme) && is_string($CFG->theme) && $CFG->theme !== '') {
                $this->maybeAdd(
                    $paths,
                    $CFG->dirroot . '/theme/' . $CFG->theme . '/' . $this->hookfileName,
                );
            }
        }

        foreach ($this->pluginContributions() as $contributed) {
            $this->maybeAdd($paths, $contributed);
        }

        return array_values(array_unique($paths));
    }

    /**
     * @return string[]
     */
    private function pluginContributions(): array
    {
        if (!function_exists('get_plugins_with_function')) {
            return [];
        }

        $function_name = 'extend_' . $this->hookPrefix . '_hookfiles';
        $contributions = [];

        try {
            $plugins = get_plugins_with_function($function_name, 'lib.php');
        } catch (Throwable) {
            return [];
        }

        if (!is_array($plugins)) {
            return [];
        }

        foreach ($plugins as $by_type) {
            if (!is_array($by_type)) {
                continue;
            }

            foreach ($by_type as $callback) {
                if (!is_callable($callback)) {
                    continue;
                }

                try {
                    $result = $callback();
                } catch (Throwable) {
                    continue;
                }

                if (!is_array($result)) {
                    continue;
                }

                foreach ($result as $candidate) {
                    if (is_string($candidate)) {
                        $contributions[] = $candidate;
                    }
                }
            }
        }

        return $contributions;
    }

    /**
     * @param string[] $paths
     */
    private function addApproved(array &$paths, string $candidate): void
    {
        if (!is_file($candidate)) {
            return;
        }

        $file = MoodleDatarootCode::inspect($this->hookPrefix, $candidate);

        if (!$file->mayRun()) {
            $this->log->warning('File in the data folder left out: ' . $candidate, [
                'state' => $file->state,
                'sha256' => $file->hash,
            ]);

            return;
        }

        $paths[] = $candidate;
    }

    /**
     * Whether the file is anywhere below the data folder, however the path is
     * written: a second slash, `..`, or a link in either direction.
     */
    private function inDataroot(string $path): bool
    {
        global $CFG;

        $folder = isset($CFG->dataroot) && is_string($CFG->dataroot) && $CFG->dataroot !== '' ? realpath($CFG->dataroot) : false;

        if ($folder === false) {
            return false;
        }

        // The file as it is, then each folder of the path, for a link that leaves the data folder.
        for ($place = $path;; $place = $parent) {
            $real = realpath($place);

            if ($real !== false && ($real === $folder || str_starts_with($real, $folder . '/'))) {
                return true;
            }

            $parent = dirname($place);

            if ($parent === $place) {
                return false;
            }
        }
    }

    /**
     * A path that the disk cannot resolve, as one of a stream wrapper, is no file of code.
     */
    private function isReadableFile(string $path): bool
    {
        return $path !== '' && realpath($path) !== false && is_file($path) && is_readable($path);
    }

    /**
     * The checked content, ready for `eval()`: without the opening tag, so that
     * `declare(strict_types=1)` stays the first statement, and with `__DIR__`
     * and `__FILE__` saying where the file is.
     */
    private function checkedCode(string $content, string $path): string
    {
        $code = '';

        foreach (PhpToken::tokenize($content) as $token) {
            $code .= match (true) {
                $token->is(T_DIR) => var_export(dirname($path), true),
                $token->is(T_FILE) => var_export($path, true),
                default => $token->text,
            };
        }

        $opened = preg_replace('/^<\?php(?=\s)/', '', $code, 1, $count);

        return $count === 1 ? (string) $opened : '?>' . $code;
    }

    /**
     * @param string[] $paths
     */
    private function maybeAdd(array &$paths, string $candidate): void
    {
        if (!$this->isReadableFile($candidate)) {
            return;
        }

        if ($this->inDataroot($candidate)) {
            $this->addApproved($paths, $candidate);

            return;
        }

        $paths[] = $candidate;
    }
}
