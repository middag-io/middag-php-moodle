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

use Middag\Framework\Shared\Util\Inflector;
use Middag\Moodle\Runtime\MoodleHostContext;
use ReflectionClass;
use ReflectionProperty;

/**
 * Resolves CRUD conventions for an entity class.
 *
 * Given an entity FQCN, discovers form class, columns, slug, title,
 * and other conventions needed by the CrudBuilder. Moodle-specific: bakes in
 * Moodle column conventions, plugin form-class layout and capability strings,
 * so it lives in the Moodle adapter rather than the platform-agnostic UI lib.
 *
 * @internal
 */
final class CrudConventionResolver
{
    /**
     * Resolve the entity slug (pluralized lowercase basename).
     */
    public static function slug(string $entity_class): string
    {
        return Inflector::slug(self::basename($entity_class));
    }

    /**
     * Resolve the display title (ucfirst pluralized).
     */
    public static function title(string $entity_class): string
    {
        return Inflector::title(self::basename($entity_class));
    }

    /**
     * Resolve the singular display name.
     */
    public static function singular(string $entity_class): string
    {
        return Inflector::singular(self::basename($entity_class));
    }

    /**
     * Discover columns from entity public properties.
     *
     * Excludes id, timecreated, timemodified, usermodified by convention.
     *
     * @return string[]
     */
    public static function columns(string $entity_class): array
    {
        if (!class_exists($entity_class)) {
            return [];
        }

        $ref = new ReflectionClass($entity_class);
        $hidden = ['id', 'timecreated', 'timemodified', 'usermodified'];
        $columns = [];

        foreach ($ref->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
            if (!in_array($prop->getName(), $hidden, true)) {
                $columns[] = $prop->getName();
            }
        }

        return $columns;
    }

    /**
     * Discover the form class by namespace convention.
     *
     * Convention: {Extension}\forms\{EntityBasename}_form
     *
     * @return null|string FQCN if found, null otherwise
     */
    public static function formClass(string $entity_class): ?string
    {
        $parts = explode('\\', $entity_class);
        $basename = end($parts);

        $ext_index = array_search('extensions', $parts, true);
        if ($ext_index === false) {
            return null;
        }

        $ext_ns = implode('\\', array_slice($parts, 0, $ext_index + 2));
        $candidate = $ext_ns . '\forms\\' . $basename . '_form';

        return class_exists($candidate) ? $candidate : null;
    }

    /**
     * Resolve capability name by convention.
     *
     * Convention: {host}:manage_{singular}, where {host} is the running host
     * component's capability prefix (e.g. local/middag for local_middag).
     *
     * @param string $component the plugin component, such as `local_example`
     */
    public static function capability(string $component, string $entity_class): string
    {
        // The suffix is the singular lowercase basename. Do NOT rtrim 's' off
        // the pluralised slug: rtrim strips every trailing 's', so a basename
        // that natively ends in 's' (Status -> slug "statuss") over-strips to
        // "statu". The basename is already singular by convention, so lowercase
        // it directly — identical to the old result for every other name.
        return MoodleHostContext::slashed($component) . ':manage_' . strtolower(self::basename($entity_class));
    }

    /**
     * Resolve route prefix by convention.
     */
    public static function routePrefix(string $entity_class): string
    {
        return Inflector::routePrefix(self::basename($entity_class));
    }

    /**
     * Class basename (last namespace segment) of an entity FQCN.
     */
    private static function basename(string $entity_class): string
    {
        $parts = explode('\\', $entity_class);

        return (string) end($parts);
    }
}
