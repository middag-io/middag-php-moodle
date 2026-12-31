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

use BackedEnum;
use InvalidArgumentException;
use Middag\Moodle\Settings\SettingsNamingPolicy;
use ReflectionEnum;

/**
 * Typed access to admin settings via canonical config keys (MDL-011).
 *
 * Takes a string-backed enum named `{slug}_config`, as Moodle names a class, or
 * `{Slug}Config`: `core_config` and `CoreConfig` give the same key. The slug
 * and the value of the case make it, through the {@see SettingsNamingPolicy}
 * (pass one of your own to use the prefix of the plugin in place of the neutral
 * one of the library). An enum with a name that gives no slug is refused, so no
 * wrong key is read in silence.
 *
 * Usage:
 *   SettingsSupport::get('local_example', core_config::debugmode)
 *   SettingsSupport::set('local_example', core_config::debugmode, '2')
 *   SettingsSupport::get('local_example', ShopConfig::sendnotice)
 *
 * @api
 */
class SettingsSupport
{
    /**
     * Read a setting value.
     *
     * @param string                    $component the plugin component, such as `local_example`
     * @param BackedEnum                $key       a string-backed enum case from a {slug}_config enum
     * @param null|SettingsNamingPolicy $policy    naming policy for the config key (null = library default `mdglib_`)
     *
     * @return mixed the stored value, or false if not found
     */
    public static function get(string $component, BackedEnum $key, ?SettingsNamingPolicy $policy = null): mixed
    {
        [$name, $extension] = self::resolve($key);

        return ConfigSupport::get(
            $component,
            ($policy ?? new SettingsNamingPolicy())->configKey($name, $extension),
        );
    }

    /**
     * Write a setting value.
     *
     * @param string                    $component the plugin component, such as `local_example`
     * @param BackedEnum                $key       a string-backed enum case
     * @param mixed                     $value     the value to store
     * @param null|SettingsNamingPolicy $policy    naming policy for the config key (null = library default `mdglib_`)
     *
     * @return bool true on success
     */
    public static function set(string $component, BackedEnum $key, mixed $value, ?SettingsNamingPolicy $policy = null): bool
    {
        [$name, $extension] = self::resolve($key);

        return ConfigSupport::setConfig(
            ($policy ?? new SettingsNamingPolicy())->configKey($name, $extension),
            $value,
            $component,
        );
    }

    /**
     * Remove a setting value.
     *
     * @param string                    $component the plugin component, such as `local_example`
     * @param BackedEnum                $key       a string-backed enum case
     * @param null|SettingsNamingPolicy $policy    naming policy for the config key (null = library default `mdglib_`)
     *
     * @return bool true on success
     */
    public static function unset(string $component, BackedEnum $key, ?SettingsNamingPolicy $policy = null): bool
    {
        [$name, $extension] = self::resolve($key);

        return ConfigSupport::unsetConfig(
            ($policy ?? new SettingsNamingPolicy())->configKey($name, $extension),
            $component,
        );
    }

    /**
     * Extract setting name and extension slug from a backed enum.
     *
     * `{slug}_config` and `{Slug}Config` both give `{slug}`.
     *
     * @return array{0: string, 1: string} [name, extension]
     *
     * @throws InvalidArgumentException when the enum name cannot be mapped onto `{slug}_config`
     */
    private static function resolve(BackedEnum $key): array
    {
        $name = (string) $key->value;

        // Extract short class name: "{component}\extensions\core\core_config" → "core_config".
        $class = (new ReflectionEnum($key))->getShortName();

        // Normalise PascalCase/camelCase spellings to snake_case ("FrameworkConfig"
        // → "framework_config") so both spellings derive the same slug.
        $normalized = strtolower(
            (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '_', $class),
        );

        if (!str_ends_with($normalized, '_config')) {
            throw new InvalidArgumentException(sprintf(
                'Settings enum %s does not follow the {slug}_config naming convention; refusing to derive a config key for case "%s".',
                $key::class,
                $key->name,
            ));
        }

        // Strip "_config" suffix to get the extension slug.
        $extension = substr($normalized, 0, -7);

        return [$name, $extension];
    }
}
