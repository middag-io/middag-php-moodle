<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Support;

use Closure;
use Middag\Moodle\Shared\Util\Debug;
use Throwable;

/**
 * Exports a product's services to Moodle's DI container.
 *
 * A product's `di_configuration` callback registers each export under its
 * component with a factory that calls its own product's `Kernel::get($id)`,
 * then calls {@see configure()} for that component. Registering boots
 * nothing: the factory builds the product's kernel when Moodle first
 * resolves the id. Every exported id carries `middag.host_entry` in the
 * product's composition root; an untagged export fails at the first
 * resolution with the tag in the message.
 *
 * With two products in one process each configure() adds only its own
 * component's exports, and an id exported twice keeps the first
 * registration; the trace names the id and the product that kept it. A
 * rejected export is traced and skipped, so one bad export never hides the
 * others. The adapter ships no export of its own.
 *
 * References Moodle DI classes (\core\di, \core\hook\di_configuration) via
 * strings only, so the class stays loadable on hosts without the hook.
 *
 * @api
 */
final class DiBridgeSupport
{
    /** @var array<string, array<string, Closure(): object>> exports by component, then by service id */
    private static array $exports = [];

    /** @var array<string, string> ids already added to Moodle's DI, with the component that added each */
    private static array $exportedIds = [];

    private function __construct() {}

    /**
     * Register an export of a product. It boots nothing.
     *
     * @param Closure(): object $factory calls the product's own `Kernel::get($id)`
     */
    public static function registerExport(string $component, string $id, Closure $factory): void
    {
        self::$exports[$component][$id] ??= $factory;
    }

    /**
     * Add a product's exports to Moodle's DI builder.
     *
     * @param object $hook the `\core\hook\di_configuration` instance
     */
    public static function configure(object $hook, string $component): void
    {
        foreach (self::$exports[$component] ?? [] as $id => $factory) {
            if (isset(self::$exportedIds[$id])) {
                Debug::trace(sprintf(
                    'DI export "%s" of %s skipped: %s already exported it and keeps it.',
                    $id,
                    $component,
                    self::$exportedIds[$id],
                ));

                continue;
            }

            try {
                $hook->add_definition($id, $factory);
                self::$exportedIds[$id] = $component;
            } catch (Throwable $throwable) {
                Debug::traceException($throwable);
            }
        }
    }

    /**
     * The ids added to Moodle's DI, for one component or for all.
     *
     * @return list<string>
     */
    public static function getExportedServiceIds(?string $component = null): array
    {
        $ids = [];

        foreach (self::$exportedIds as $id => $owner) {
            if ($component === null || $owner === $component) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Forget every registration. Only a test may call it.
     */
    public static function reset(): void
    {
        self::$exports = [];
        self::$exportedIds = [];
    }
}
