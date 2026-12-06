<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Ports;

use Middag\Framework\Translation\Conformance\TranslatorConformanceTestCase;
use Middag\Moodle\Runtime\MoodleHostContext;
use Middag\Moodle\Translation\MoodleTranslator;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The framework's translator kit against Moodle's real string manager and the
 * language file of a fixture plugin.
 *
 * @internal
 */
#[CoversClass(MoodleTranslator::class)]
final class MoodleTranslatorPortTest extends TranslatorConformanceTestCase
{
    protected function createTranslator(): TranslatorInterface
    {
        return new MoodleTranslator(MoodleHostContext::fromComponent('local_fixtureone'));
    }

    protected function knownId(): array
    {
        return ['id' => 'conformance.known', 'domain' => 'validators', 'text' => 'Known text'];
    }
}
