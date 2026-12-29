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
use Middag\Framework\Kernel\Module\AbstractModule;
use Psr\Container\ContainerInterface;

/** A module that is off, with a reason of its own or with none, or that only needs others. */
final class SwitchModule extends AbstractModule
{
    /**
     * @param Closure(string): void $record
     * @param list<string>          $needs
     * @param null|string           $why    null is on, and an empty text is off with no reason
     */
    public function __construct(
        private readonly string $name,
        private readonly Closure $record,
        private readonly array $needs = [],
        private readonly ?string $why = null,
    ) {}

    public function getName(): string
    {
        return $this->name;
    }

    public function getDependencies(): array
    {
        return $this->needs;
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
        return $this->why === null;
    }

    public function whyDisabled(): string
    {
        return $this->why === null || $this->why === '' ? parent::whyDisabled() : $this->why;
    }
}
