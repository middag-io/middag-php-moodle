<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Config;

use Generator;
use Middag\Framework\Kernel\ConfigOrigin;
use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\Framework\Kernel\Enum\ConfigSource;
use Middag\Moodle\Support\ConfigSupport;

/**
 * Moodle configuration resolver.
 *
 * The closest value wins: the one of the entity, the setting `{key}_{entity}`, and
 * then the general one. So a general value that `config.php` forces is not a lock
 * for an entity that has its own; to force it, `config.php` fixes the setting of
 * that entity.
 *
 * @internal
 */
final readonly class MoodleConfigResolver implements ConfigResolverInterface
{
    public function __construct(
        private string $component,
    ) {}

    public function get(string $key, ?string $entitySlug = null, string $default = '', bool $allowEmpty = false): string
    {
        foreach ($this->values($key, $entitySlug, $allowEmpty) as [, , $value]) {
            return $value;
        }

        return $default;
    }

    public function origin(string $key, ?string $entitySlug = null, bool $allowEmpty = false): ConfigOrigin
    {
        $winner = null;
        $overridden = [];

        foreach ($this->values($key, $entitySlug, $allowEmpty) as [$source, $name]) {
            $winner ??= [$source, $name];

            if ($source !== $winner[0] && !in_array($source, $overridden, true)) {
                $overridden[] = $source;
            }
        }

        return $winner === null
            ? new ConfigOrigin(ConfigSource::Default)
            : new ConfigOrigin($winner[0], $this->component . '/' . $winner[1], $overridden);
    }

    public function has(string $key, ?string $entitySlug = null): bool
    {
        return $this->get($key, $entitySlug) !== '';
    }

    /**
     * Every value held for the key, the one that wins first: the setting of the
     * entity, `{key}_{entity}`, and then the one with no entity. In each, what
     * `config.php` forces (`$CFG->forced_plugin_settings`) comes before what was
     * saved on a screen. A blank value is no value, unless the setting accepts it.
     *
     * @return Generator<int, array{ConfigSource, string, string}>
     */
    private function values(string $key, ?string $entitySlug, bool $allowEmpty): Generator
    {
        global $CFG;

        $forced = $CFG->forced_plugin_settings[$this->component] ?? [];

        foreach ($entitySlug === null ? [$key] : [$key . '_' . $entitySlug, $key] as $name) {
            if (isset($forced[$name]) && ($allowEmpty || (string) $forced[$name] !== '')) {
                yield [ConfigSource::Environment, $name, (string) $forced[$name]];
            }

            // get_config() answers the forced value over the saved one.
            $value = isset($forced[$name]) ? $this->saved($name) : ConfigSupport::get($this->component, $name);

            if (!in_array($value, [false, null], true) && ($allowEmpty || (string) $value !== '')) {
                yield [ConfigSource::Screen, $name, (string) $value];
            }
        }
    }

    /** The value in the table, which `get_config()` hides when `config.php` forces another. */
    private function saved(string $name): ?string
    {
        global $DB;

        $value = $DB->get_field('config_plugins', 'value', ['plugin' => $this->component, 'name' => $name]);

        return $value === false ? null : (string) $value;
    }
}
