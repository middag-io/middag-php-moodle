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

use LogicException;
use Middag\Framework\Kernel\Contract\FacadeInterface;
use Middag\Framework\Kernel\Contract\FacadeLoaderInterface;
use ReflectionClass;

/**
 * Finds the product's facade classes in the directories it declares.
 *
 * Each directory is relative to the plugin directory and lives under
 * `classes/`, so Moodle's autoloader maps it to the component's namespace
 * (`classes/facade` → `{component}\facade`). The default is `classes/facade`.
 * There is no fixed scan of other directories and no cache: the result goes
 * into the compiled container, which is the cache.
 *
 * @experimental
 */
final readonly class FacadeLoader implements FacadeLoaderInterface
{
    public const string DEFAULT_DIRECTORY = 'classes/facade';

    /**
     * @param string       $projectRoot the plugin directory
     * @param string       $component   the plugin's component, the root of its namespace
     * @param list<string> $directories directories under `classes/`, relative to the plugin directory
     */
    public function __construct(
        private string $projectRoot,
        private string $component,
        private array $directories = [self::DEFAULT_DIRECTORY],
    ) {
        foreach ($directories as $directory) {
            if ($directory !== 'classes' && !str_starts_with($directory, 'classes/')) {
                throw new LogicException(sprintf('The facade directory "%s" of %s is not under classes/.', $directory, $component));
            }
        }
    }

    public function load(): void
    {
        $this->getDefinitions();
    }

    /**
     * @return array<string, class-string<FacadeInterface>> short name to class
     */
    public function getDefinitions(): array
    {
        $map = [];

        foreach ($this->directories as $directory) {
            $path = rtrim($this->projectRoot, '/') . '/' . $directory;
            $relative = trim(substr($directory, \strlen('classes')), '/');
            $namespace = $this->component . ($relative === '' ? '' : '\\' . str_replace('/', '\\', $relative));

            $map += $this->scan($path, $namespace);
        }

        return $map;
    }

    /**
     * @return array<string, class-string<FacadeInterface>>
     */
    private function scan(string $path, string $namespace): array
    {
        if (!is_dir($path)) {
            return [];
        }

        $map = [];

        foreach (glob($path . '/*.php') ?: [] as $file) {
            $short = basename($file, '.php');
            $class = $namespace . '\\' . $short;

            if (!class_exists($class) || !is_subclass_of($class, FacadeInterface::class)) {
                continue;
            }

            if ((new ReflectionClass($class))->isAbstract()) {
                continue;
            }

            $map[$short] = $class;
        }

        return $map;
    }
}
