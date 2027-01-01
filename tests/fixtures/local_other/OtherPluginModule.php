<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// A class of another plugin: Moodle finds it by the first namespace.

namespace local_other;

use Closure;
use Middag\Framework\Kernel\Contract\ModuleInterface;
use Psr\Container\ContainerInterface;

/**
 * @internal
 */
final readonly class OtherPluginModule implements ModuleInterface
{
    /**
     * @param Closure(string): void $record
     * @param list<string>          $dependencies
     * @param null|Closure(): bool  $enabled
     */
    public function __construct(
        private string $name,
        private Closure $record,
        private array $dependencies = [],
        private ?Closure $enabled = null,
    ) {}

    public function getName(): string
    {
        return $this->name;
    }

    public function getLabel(): string
    {
        return $this->name;
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getDependencies(): array
    {
        return $this->dependencies;
    }

    public function register(ContainerInterface $container): void
    {
        ($this->record)('register');
    }

    public function boot(): void
    {
        ($this->record)('boot');
    }

    public function isEnabled(): bool
    {
        return !$this->enabled instanceof Closure || ($this->enabled)();
    }

    public function isAvailable(): bool
    {
        return true;
    }
}
