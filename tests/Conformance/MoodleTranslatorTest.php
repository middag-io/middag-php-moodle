<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Conformance;

use Middag\Framework\Translation\Conformance\TranslatorConformanceTestCase;
use Middag\Moodle\Runtime\MoodleHostContext;
use Middag\Moodle\Translation\MoodleTranslator;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The translator passes the framework's conformance kit, with a second locale
 * in which the known id has another text.
 *
 * @internal
 */
#[CoversClass(MoodleTranslator::class)]
final class MoodleTranslatorTest extends TranslatorConformanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['__middag_test_current_language'] = 'en';
        $GLOBALS['__middag_test_strings'] = [
            'en' => ['local_example' => ['conformance.known' => 'Known text']],
            'pt_br' => ['local_example' => ['conformance.known' => 'Texto conhecido']],
        ];
        $GLOBALS['__middag_test_get_string'] = static fn (string $identifier, string $component): string => $GLOBALS['__middag_test_strings'][current_language()][$component][$identifier] ?? '[[' . $identifier . ']]';
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_current_language'], $GLOBALS['__middag_test_strings'], $GLOBALS['__middag_test_get_string'], $GLOBALS['__middag_test_manager_get_string']);

        parent::tearDown();
    }

    protected function createTranslator(): TranslatorInterface
    {
        return new MoodleTranslator(new MoodleHostContext('local_example'));
    }

    protected function knownId(): array
    {
        return ['id' => 'conformance.known', 'domain' => 'validators', 'text' => 'Known text'];
    }

    protected function otherLocale(): array
    {
        return ['locale' => 'pt_br', 'text' => 'Texto conhecido'];
    }
}
