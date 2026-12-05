<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Architecture;

use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The adapter registers no `moodle.*` service, synthetic or not, and exports
 * none to Moodle's DI.
 *
 * @internal
 */
#[CoversNothing]
final class NoSyntheticMoodleServicesTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function noSourceNamesAMoodleServiceId(): void
    {
        $hits = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/[\'"]moodle\.[a-z_]+[\'"]|setSynthetic\(/', self::codeOnly($code)) === 1) {
                $hits[] = $path;
            }
        }

        self::assertSame([], $hits);
    }

    #[Test]
    public function theBootstrapRegistersNoSyntheticService(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        foreach ($builder->getDefinitions() as $id => $definition) {
            if ($id === 'service_container') {
                continue;
            }

            self::assertFalse($definition->isSynthetic(), $id);
            self::assertStringStartsNotWith('moodle.', $id);
        }
    }
}
