<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Settings;

use Middag\Moodle\Definition\Contract\DefinitionInterface;
use Middag\Moodle\Settings\Page;
use Middag\Moodle\Settings\SettingsResolver;
use Middag\Moodle\Settings\Type\Checkbox;
use Middag\Moodle\Settings\Type\Text;
use Middag\Moodle\Tests\Definition\DefinitionSamples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * MDL-016 item 8: settings are resolved at run time, not from a definition.
 * No definition class renders a setting, and SettingsResolver builds the
 * admin pages from the objects it receives on each call, with no state kept
 * between calls.
 *
 * @internal
 */
#[CoversClass(SettingsResolver::class)]
final class SettingsResolverRuntimeTest extends TestCase
{
    #[Test]
    public function noDefinitionRendersASetting(): void
    {
        foreach (array_keys(DefinitionSamples::factories()) as $class) {
            $source = (string) file_get_contents((string) (new ReflectionClass($class))->getFileName());

            self::assertStringNotContainsString('Middag\Moodle\Settings', $source, $class . ' must not depend on Settings/');
            self::assertDoesNotMatchRegularExpression('/\badmin_setting/i', $source, $class . ' must not build an admin setting');
        }

        foreach (glob(__DIR__ . '/../../src/Settings/{,*/}*.php', GLOB_BRACE) ?: [] as $file) {
            $class = 'Middag\Moodle\Settings\\' . str_replace('/', '\\', substr($file, strlen(__DIR__ . '/../../src/Settings/'), -4));

            if (class_exists($class)) {
                self::assertFalse(
                    (new ReflectionClass($class))->implementsInterface(DefinitionInterface::class),
                    $class . ' must not be a static-file definition',
                );
            }
        }
    }

    #[Test]
    public function theResolverKeepsNoStateBetweenCalls(): void
    {
        $reflection = new ReflectionClass(SettingsResolver::class);

        self::assertTrue($reflection->isReadOnly());
        self::assertSame([], $reflection->getProperties(ReflectionProperty::IS_STATIC));
        self::assertSame([], $reflection->getStaticProperties());
    }

    #[Test]
    public function eachCallResolvesTheSettingsItReceives(): void
    {
        $resolver = new SettingsResolver();

        $first = $resolver->resolveExtensionPages('core', [new Page('general', settings: [new Text('apikey')])], 'local_example');
        $second = $resolver->resolveExtensionPages('core', [
            new Page('general', settings: [new Text('apikey'), new Checkbox('enabled')]),
            new Page('advanced', settings: [new Text('endpoint')]),
        ], 'local_example');
        $third = $resolver->resolveExtensionPages('core', [], 'local_example');

        self::assertCount(1, $first);
        self::assertCount(1, $first[0]->settings);

        self::assertCount(2, $second);
        self::assertCount(2, $second[0]->settings);
        self::assertCount(1, $second[1]->settings);
        self::assertNotSame($first[0], $second[0]);

        self::assertSame([], $third);
    }
}
