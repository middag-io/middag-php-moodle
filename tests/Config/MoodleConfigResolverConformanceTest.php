<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Config;

use Middag\Framework\Kernel\Conformance\ConfigResolverConformanceTestCase;
use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\Framework\Kernel\Enum\ConfigSource;
use Middag\Moodle\Config\MoodleConfigResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use stdClass;

/**
 * @internal
 */
#[CoversClass(MoodleConfigResolver::class)]
final class MoodleConfigResolverConformanceTest extends ConfigResolverConformanceTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_config'], $GLOBALS['CFG'], $GLOBALS['DB']);
    }

    #[Test]
    public function aForcedValueWinsAndSaysThatTheScreenAlsoHadOne(): void
    {
        $previous = $GLOBALS['DB'] ?? null;
        $GLOBALS['DB'] = new class {
            public function get_field(): string
            {
                return 'saved';
            }
        };
        $GLOBALS['CFG'] = new stdClass();
        $GLOBALS['CFG']->forced_plugin_settings = ['local_example' => ['key' => 'forced', 'blank' => '']];

        $resolver = $this->createResolver();
        $origin = $resolver->origin('key');
        $value = $resolver->get('key');
        // Blank forced: the saved value answers.
        $blank = $resolver->get('blank');
        $GLOBALS['DB'] = $previous;

        self::assertSame(['forced', 'saved'], [$value, $blank]);
        self::assertSame(ConfigSource::Environment, $origin->source);
        self::assertSame([ConfigSource::Screen], $origin->overridden);
    }

    protected function createResolverWithTwoSources(string $key, string $winner, string $loser): ConfigResolverInterface
    {
        $GLOBALS['CFG'] = new stdClass();
        $GLOBALS['CFG']->forced_plugin_settings = ['local_example' => [$key => $winner]];
        $GLOBALS['DB'] = new class($loser) {
            public function __construct(private readonly string $value) {}

            public function get_field(): string
            {
                return $this->value;
            }
        };
        $this->seed($key, null, $winner);

        return $this->createResolver();
    }

    protected function createResolverWithAFixedGeneralValue(string $key, string $entitySlug, string $general, string $own): ConfigResolverInterface
    {
        $GLOBALS['CFG'] = new stdClass();
        $GLOBALS['CFG']->forced_plugin_settings = ['local_example' => [$key => $general]];
        $GLOBALS['DB'] = new class {
            public function get_field(): false
            {
                return false;
            }
        };
        $this->seed($key, $entitySlug, $own);

        return $this->createResolver();
    }

    protected function createResolver(): ConfigResolverInterface
    {
        return new MoodleConfigResolver('local_example');
    }

    protected function seed(string $key, ?string $entitySlug, string $value): void
    {
        $GLOBALS['__middag_test_config'][$entitySlug === null ? $key : $key . '_' . $entitySlug] = $value;
    }
}
