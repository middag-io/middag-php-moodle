<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Setting;

use cache_helper;
use Middag\Framework\Kernel\Contract\ConfigResolverInterface;

/**
 * The sources of a case, in the ones that a plugin has in Moodle: what
 * `config.php` fixes is the environment, and what the administrator saves is
 * the screen. There is no file in Git: it is the value that the code says when
 * nobody said another.
 *
 * The library has no declaration of a setting. The type and the default are said
 * by who reads, so they are here. Nothing is refused, and nothing says that what
 * was loaded is good.
 */
final class SettingAdapter
{
    /** @var array<string, mixed> */
    private array $file = [];

    /** @param array<string, mixed> $suite */
    public function __construct(private readonly array $suite, private readonly ConfigResolverInterface $resolver)
    {
        $this->clear();
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function load(array $step): array
    {
        $this->clear();
        $sources = array_column($step['sources'], 1, 0);
        $this->fix(array_map(self::text(...), $sources['environment']));
        $this->save(array_map(self::text(...), $sources['screen'] ?? []));
        $this->file = $sources['file'] ?? [];

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function value(array $step): array
    {
        $setting = $this->suite['settings'][$step['name']];
        $blank = $setting['blank'] ?? $setting['type'] === 'list';
        $origin = $this->resolver->origin($step['name'], allowEmpty: $blank);

        return [
            'value' => self::typed($setting['type'], $this->resolver->get($step['name'], default: self::text($this->file[$step['name']] ?? $setting['default'] ?? ''), allowEmpty: $blank)),
            'origin' => $origin->source->value,
            'overridden' => array_column($origin->overridden, 'value'),
        ];
    }

    public function clear(): void
    {
        $this->fix([]);

        foreach (array_keys((array) get_config('local_cases')) as $name) {
            if ($name !== 'version') {
                unset_config($name, 'local_cases');
            }
        }
    }

    /** @param array<string, string> $values */
    private function fix(array $values): void
    {
        global $CFG;

        $CFG->forced_plugin_settings['local_cases'] = $values;
    }

    /** @param array<string, string> $values */
    private function save(array $values): void
    {
        global $DB;

        foreach ($values as $name => $value) {
            // As the screen left it before config.php fixed another one.
            $DB->insert_record('config_plugins', (object) ['plugin' => 'local_cases', 'name' => $name, 'value' => $value]);
        }
        cache_helper::invalidate_by_definition('core', 'config', [], 'local_cases');
    }

    private static function text(mixed $value): string
    {
        return is_bool($value) ? ($value ? '1' : '0') : (is_array($value) ? implode(',', $value) : (string) $value);
    }

    private static function typed(string $type, string $value): mixed
    {
        return match ($type) {
            'integer' => (int) $value,
            'boolean' => (bool) $value,
            'list' => $value === '' ? [] : explode(',', $value),
            default => $value,
        };
    }
}
