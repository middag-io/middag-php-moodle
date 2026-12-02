<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Settings;

use admin_settingpage;
use Middag\Moodle\Support\LangSupport;

/**
 * Translates framework settings to Moodle admin_setting instances.
 *
 * Key naming is delegated to the injected {@see SettingsNamingPolicy}
 * (default: the library's neutral `mdglib_` prefix — a real product such as
 * MIDDAG injects its own prefix explicitly, see MDL-021) so a client plugin
 * on the same host can run its own resolver without colliding with another
 * consumer's keys.
 *
 * Public surface: the rest of the `Settings/` family is `@api`, and consumers
 * type-hint the resolver when they build a settings tree of their own.
 *
 * @api
 */
final readonly class SettingsResolver
{
    public function __construct(
        private SettingsNamingPolicy $policy = new SettingsNamingPolicy(),
    ) {}

    /**
     * Resolve a setting name to its canonical config key under this
     * resolver's naming policy.
     *
     * Convention: {prefix}{extension}_{name} (MDL-011).
     *
     * @param string $name      the raw setting name declared in the typed DSL
     * @param string $extension the extension slug (e.g. "core", "shop")
     *
     * @return string the canonical config key
     */
    public function configKey(string $name, string $extension): string
    {
        return $this->policy->configKey($name, $extension);
    }

    /**
     * Resolve extension settings into Moodle admin_settingpage objects.
     *
     * Iterates the settings array. For each page instance, creates an
     * admin_settingpage and adds its child settings as admin_setting objects.
     *
     * @param string $extensionName the extension identifier
     * @param array  $settings      array of page and/or setting instances
     * @param string $pluginName    the plugin frankenstyle name
     *
     * @return admin_settingpage[] array of admin_settingpage objects
     */
    public function resolveExtensionPages(
        string $extensionName,
        array $settings,
        string $pluginName,
    ): array {
        $pages = [];

        foreach ($settings as $setting) {
            if ($setting instanceof Page) {
                $admin_page = new admin_settingpage(
                    $setting->resolveId($extensionName, $pluginName),
                    LangSupport::getString($setting->resolveLabel($extensionName), $pluginName),
                );

                foreach ($setting->settings as $child) {
                    if ($child instanceof AbstractSetting) {
                        $child->useNamingPolicy($this->policy);
                        $admin_page->add($child->toMoodleSetting($extensionName, $pluginName));
                    }
                }

                $pages[] = $admin_page;
            }
        }

        return $pages;
    }
}
