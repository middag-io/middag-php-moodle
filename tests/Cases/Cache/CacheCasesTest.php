<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Cache;

use Middag\Framework\Tests\Cases\Cache\App\src\CaseClock;
use Middag\Framework\Tests\Cases\Cache\App\src\Store;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/** @internal */
final class CacheCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'cache';
    }

    protected static function elsewhere(): array
    {
        // Who waits while another process reads the source is of the pool in files: an area of Moodle has no such turn.
        return ['k30' => []];
    }

    protected static function known(): array
    {
        return self::ofTheFramework('k06', 'k21', 'k22');
    }

    /** The pool of the plugin is an area of the cache of Moodle, with the clock of the case. */
    protected function adjust(ContainerBuilder $builder, string $projectDir): void
    {
        $builder->register(CaseClock::class, CaseClock::class);
        $builder->setAlias(ClockInterface::class, CaseClock::class);
        $pool = $builder->register('cache.app', MoodleMucAdapter::class)->setArguments(['local_cases', 'cases', '', 0, new Reference(CaseClock::class)]);

        if (Store::$tags) {
            $builder->setDefinition('cases.muc', $pool);
            // Each reading is another request, so no number of a group is remembered.
            $builder->register('cache.app', TagAwareAdapter::class)->setArguments([new Reference('cases.muc'), null, 0]);
        }
    }

    protected function adapter(array $suite, array $case, string $path): CacheAdapter
    {
        return new CacheAdapter($suite, $case, $this->project->directory);
    }
}
