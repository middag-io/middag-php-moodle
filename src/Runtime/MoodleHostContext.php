<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime;

use core\component as core_component;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Moodle\Exception\MoodleConfigurationException;

/**
 * The component identity of one product: its frankenstyle name, its asset
 * version and its directory.
 *
 * Each product's kernel builds its own instance with {@see fromComponent()}
 * and hands it to the container; nothing in the library keeps a process-wide
 * component, so two products in one process never read each other's identity.
 *
 * @api
 */
final readonly class MoodleHostContext implements HostComponentContextInterface
{
    private const string DEFAULT_ASSET_VERSION = '0';

    public function __construct(
        private string $componentName,
        private string $assetVersion = self::DEFAULT_ASSET_VERSION,
        private ?string $basePath = null,
    ) {
        if ($componentName === '' || !str_contains($componentName, '_')) {
            throw new MoodleConfigurationException(sprintf(
                'A Moodle component name is "<type>_<name>"; "%s" is not one.',
                $componentName,
            ));
        }
    }

    /**
     * Build the context of a component from Moodle's component registry and
     * the plugin's stored version. It boots nothing.
     */
    public static function fromComponent(string $component): self
    {
        return new self(
            componentName: $component,
            assetVersion: self::resolveAssetVersion($component),
            basePath: self::resolveBasePath($component),
        );
    }

    public function componentName(): string
    {
        return $this->componentName;
    }

    public function assetVersion(): string
    {
        return $this->assetVersion;
    }

    public function basePath(): ?string
    {
        return $this->basePath;
    }

    /**
     * The component with its first underscore turned into a slash, the form
     * Moodle uses for capabilities and URL paths (`local_example` → `local/example`).
     */
    public function capabilityComponent(): string
    {
        return self::slashed($this->componentName);
    }

    /** The plugin's path under `wwwroot`, such as `/local/example`. */
    public function baseUrlPath(): string
    {
        return '/' . $this->capabilityComponent();
    }

    /** The slashed form of any component name. */
    public static function slashed(string $component): string
    {
        return preg_replace('/_/', '/', $component, 1) ?? $component;
    }

    private static function resolveAssetVersion(string $component): string
    {
        if (!\function_exists('get_config')) {
            return self::DEFAULT_ASSET_VERSION;
        }

        $version = get_config($component, 'version');

        if (\is_string($version) && $version !== '') {
            return $version;
        }

        if (\is_int($version) || \is_float($version)) {
            return (string) $version;
        }

        return self::DEFAULT_ASSET_VERSION;
    }

    private static function resolveBasePath(string $component): ?string
    {
        if (!class_exists(core_component::class)) {
            return null;
        }

        // The real API answers null for an unknown component; the stubs type it string.
        $directory = core_component::get_component_directory($component);

        return $directory === '' ? null : $directory;
    }
}
