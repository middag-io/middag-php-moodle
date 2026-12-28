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

use Middag\Framework\Kernel\ConfigOrigin;
use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\Framework\Kernel\Enum\ConfigSource;
use Middag\Moodle\Support\ConfigSupport;

/**
 * Moodle configuration resolver.
 *
 * Resolves config values from Moodle's get_config() API.
 * A value for an entity is the setting `{key}_{entity}`.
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
        $answer = $this->answer($key, $entitySlug, $allowEmpty);

        return $answer === null ? $default : $answer[2];
    }

    public function origin(string $key, ?string $entitySlug = null, bool $allowEmpty = false): ConfigOrigin
    {
        $answer = $this->answer($key, $entitySlug, $allowEmpty);

        if ($answer === null) {
            return new ConfigOrigin(ConfigSource::Default);
        }

        [$source, $name] = $answer;
        $overridden = [];

        // A forced value hides the one saved on the screen: say that it exists.
        if ($source === ConfigSource::Environment && $this->saved($name) !== null) {
            $overridden[] = ConfigSource::Screen;
        }

        return new ConfigOrigin($source, $this->component . '/' . $name, $overridden);
    }

    public function has(string $key, ?string $entitySlug = null): bool
    {
        return $this->answer($key, $entitySlug, false) !== null;
    }

    /**
     * The source, the setting and the value that answer: what `config.php`
     * forces (`$CFG->forced_plugin_settings`), then what was saved on a screen.
     * In each, the setting of the entity, `{key}_{entity}`, comes before the
     * one with no entity. A blank value is no value, unless the setting accepts
     * it.
     *
     * @return null|array{ConfigSource, string, string}
     */
    private function answer(string $key, ?string $entitySlug, bool $allowEmpty): ?array
    {
        global $CFG;

        $names = $entitySlug === null ? [$key] : [$key . '_' . $entitySlug, $key];
        $forced = $CFG->forced_plugin_settings[$this->component] ?? [];

        foreach ($names as $name) {
            if (isset($forced[$name]) && ($allowEmpty || (string) $forced[$name] !== '')) {
                return [ConfigSource::Environment, $name, (string) $forced[$name]];
            }
        }

        foreach ($names as $name) {
            // get_config() answers the forced value over the saved one.
            $value = isset($forced[$name]) ? $this->saved($name) : ConfigSupport::get($this->component, $name);

            if (!in_array($value, [false, null], true) && ($allowEmpty || $value !== '')) {
                return [ConfigSource::Screen, $name, (string) $value];
            }
        }

        return null;
    }

    /**
     * The value in the table, which `get_config()` hides when `config.php`
     * forces another.
     */
    private function saved(string $name): ?string
    {
        global $CFG, $DB;

        if (!isset($CFG->forced_plugin_settings[$this->component][$name])) {
            return null;
        }

        $value = $DB->get_field('config_plugins', 'value', ['plugin' => $this->component, 'name' => $name]);

        return $value === false ? null : (string) $value;
    }
}
