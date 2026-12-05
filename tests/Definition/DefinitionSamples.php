<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Definition;

use Closure;
use Middag\Moodle\Definition\CacheDefinition;
use Middag\Moodle\Definition\CapabilityDefinition;
use Middag\Moodle\Definition\CheckDefinition;
use Middag\Moodle\Definition\Contract\DefinitionInterface;
use Middag\Moodle\Definition\EventDefinition;
use Middag\Moodle\Definition\FileAreaDefinition;
use Middag\Moodle\Definition\HookDefinition;
use Middag\Moodle\Definition\LangDefinition;
use Middag\Moodle\Definition\MessageDefinition;
use Middag\Moodle\Definition\ServiceDefinition;
use Middag\Moodle\Definition\WebServiceDefinition;

/**
 * The ten definition classes of MDL-016, each with a factory that builds a
 * minimal instance for a given version range. Shared by the definition tests
 * of the unit suite and of the no-host suite, so both prove the same list.
 *
 * @internal
 */
final class DefinitionSamples
{
    /**
     * Class name => factory(minMoodle, maxMoodle).
     *
     * @return array<class-string<DefinitionInterface>, Closure(?string, ?string): DefinitionInterface>
     */
    public static function factories(): array
    {
        return [
            CacheDefinition::class => static fn (?string $min, ?string $max): DefinitionInterface => new CacheDefinition(
                name: 'sample',
                minMoodle: $min,
                maxMoodle: $max,
            ),
            CapabilityDefinition::class => static fn (?string $min, ?string $max): DefinitionInterface => new CapabilityDefinition(
                name: 'local/example:view',
                archetypes: ['manager'],
                minMoodle: $min,
                maxMoodle: $max,
            ),
            CheckDefinition::class => static fn (?string $min, ?string $max): DefinitionInterface => new CheckDefinition(
                name: 'sample',
                classname: 'local_example\check\sample',
                minMoodle: $min,
                maxMoodle: $max,
            ),
            EventDefinition::class => static fn (?string $min, ?string $max): DefinitionInterface => new EventDefinition(
                name: 'sample_created',
                minMoodle: $min,
                maxMoodle: $max,
            ),
            FileAreaDefinition::class => static fn (?string $min, ?string $max): DefinitionInterface => new FileAreaDefinition(
                name: 'attachments',
                minMoodle: $min,
                maxMoodle: $max,
            ),
            HookDefinition::class => static fn (?string $min, ?string $max): DefinitionInterface => new HookDefinition(
                hookClass: 'core\hook\after_config',
                callback: 'local_example\hook_callbacks::after_config',
                minMoodle: $min,
                maxMoodle: $max,
            ),
            LangDefinition::class => static fn (?string $min, ?string $max): DefinitionInterface => new LangDefinition(
                key: 'sample',
                strings: ['en' => 'Sample'],
                minMoodle: $min,
                maxMoodle: $max,
            ),
            MessageDefinition::class => static fn (?string $min, ?string $max): DefinitionInterface => new MessageDefinition(
                name: 'sample',
                minMoodle: $min,
                maxMoodle: $max,
            ),
            ServiceDefinition::class => static fn (?string $min, ?string $max): DefinitionInterface => new ServiceDefinition(
                name: 'local_example_sample',
                classname: 'local_example\external\sample',
                minMoodle: $min,
                maxMoodle: $max,
            ),
            WebServiceDefinition::class => static fn (?string $min, ?string $max): DefinitionInterface => new WebServiceDefinition(
                name: 'sample',
                shortname: 'local_example_sample',
                functions: ['local_example_sample'],
                minMoodle: $min,
                maxMoodle: $max,
            ),
        ];
    }

    /**
     * @return array<string, array{class-string<DefinitionInterface>, Closure(?string, ?string): DefinitionInterface}>
     */
    public static function provider(): array
    {
        $cases = [];

        foreach (self::factories() as $class => $factory) {
            $cases[substr($class, (int) strrpos($class, '\\') + 1)] = [$class, $factory];
        }

        return $cases;
    }
}
