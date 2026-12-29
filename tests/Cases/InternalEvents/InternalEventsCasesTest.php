<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\InternalEvents;

use Middag\Framework\Tests\Cases\InternalEvents\App\src\Services;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** @internal */
final class InternalEventsCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'internal-events';
    }

    protected static function known(): array
    {
        return self::ofTheFramework('s13');
    }

    protected function adjust(ContainerBuilder $builder, string $projectDir): void
    {
        // It asks for a connection that only an application with no host has. The ports of the plugin are in its place.
        $builder->removeDefinition(Services::class);
    }

    protected function adapter(array $suite, array $case, string $path): InternalEventsAdapter
    {
        return new InternalEventsAdapter($suite, $this->project->directory);
    }
}
