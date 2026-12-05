<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use Closure;
use Middag\Framework\Kernel\Contract\ModuleInterface;
use Psr\Container\ContainerInterface;

/** A module that records its register() and boot() calls. */
final readonly class FixtureModule implements ModuleInterface
{
    /**
     * @param Closure(string): void $record
     */
    public function __construct(
        private Closure $record,
    ) {}

    public function getName(): string
    {
        return 'fixture';
    }

    public function getLabel(): string
    {
        return 'Fixture';
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    public function getDependencies(): array
    {
        return [];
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
        return true;
    }

    public function isAvailable(): bool
    {
        return true;
    }
}
