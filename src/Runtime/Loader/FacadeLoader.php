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
 * @api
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
     * The facade classes found in the declared directories, keyed by the
     * short name each class declares (`ReflectionClass::getShortName()`),
     * compared byte for byte.
     *
     * The same class found twice (a directory declared twice, or two file
     * names that resolve to one class) counts once. Two different facade
     * classes with the same short name, across directories, are refused with
     * a `LogicException` that names both: the facade a product reaches would
     * otherwise depend on the scan order.
     *
     * @return array<string, class-string<FacadeInterface>> short name to class
     *
     * @throws LogicException when two facade classes share a short name
     */
    public function getDefinitions(): array
    {
        $map = [];

        foreach ($this->directories as $directory) {
            $path = rtrim($this->projectRoot, '/') . '/' . $directory;
            $relative = trim(substr($directory, \strlen('classes')), '/');
            $namespace = $this->component . ($relative === '' ? '' : '\\' . str_replace('/', '\\', $relative));

            foreach ($this->scan($path, $namespace) as $class) {
                $short = (new ReflectionClass($class))->getShortName();
                $known = $map[$short] ?? null;

                if ($known !== null && $known !== $class) {
                    throw new LogicException(sprintf(
                        'The facades %s and %s of %s share the short name "%s": rename one of them.',
                        $known,
                        $class,
                        $this->component,
                        $short,
                    ));
                }

                $map[$short] = $class;
            }
        }

        return $map;
    }

    /**
     * @return list<class-string<FacadeInterface>> the concrete facade classes of the directory
     */
    private function scan(string $path, string $namespace): array
    {
        if (!is_dir($path)) {
            return [];
        }

        $classes = [];

        foreach (glob($path . '/*.php') ?: [] as $file) {
            $class = $namespace . '\\' . basename($file, '.php');

            if (!class_exists($class) || !is_subclass_of($class, FacadeInterface::class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract()) {
                continue;
            }

            $classes[] = $reflection->getName();
        }

        return $classes;
    }
}
