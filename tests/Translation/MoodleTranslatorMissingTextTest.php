<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Translation;

use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Logging\ErrorLogCapture;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Translation\MoodleTranslator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Alias;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A text that a service asks for and that no language has is said in the log
 * of a site with no debug, and the key shows.
 *
 * @internal
 */
#[CoversClass(MoodleTranslator::class)]
#[CoversClass(MoodleBootstrap::class)]
#[RunTestsInSeparateProcesses]
final class MoodleTranslatorMissingTextTest extends KernelTestCase
{
    #[Test]
    public function aKeyThatNoLanguageHasIsSaidOnceForEachLanguage(): void
    {
        $GLOBALS['__middag_test_current_language'] = 'en';
        $GLOBALS['__middag_test_strings'] = ['en' => [QueueComposition::COMPONENT => ['greeting' => 'Hello']], 'pt_br' => []];
        QueueComposition::install(extra: static function (ContainerBuilder $builder): void {
            $builder->setAlias('test.translator', new Alias(TranslatorInterface::class, true));
        }, recordingLogger: false);
        PluginAKernel::init();
        $translator = PluginAKernel::container()->get('test.translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        // What was said stays in the cache, which the next run may still have.
        $key = 'orders.no_such_text_' . bin2hex(random_bytes(6));

        $log = ErrorLogCapture::during(static function () use ($translator, $key): void {
            $translator->trans('greeting');
            self::assertSame($key, $translator->trans($key));
            $translator->trans($key);
            $translator->trans($key, [], null, 'pt_br');
            $translator->trans('This value should not be blank.', [], 'validators');
        });

        $lines = array_values(array_filter(explode("\n", $log), static fn (string $line): bool => str_contains($line, 'no translation')));
        self::assertCount(2, $lines, $log);
        self::assertStringContainsString($key . ' (' . QueueComposition::COMPONENT . '), for en.', $lines[0]);
        self::assertStringContainsString('for pt_br.', $lines[1]);
    }
}
