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

use PhpToken;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MDL-003: the `Support/` wrappers hold no state outside the categories
 * FW-016 allows. Static properties are the closed list below, each a
 * registration seam the composition root writes or a cache of immutable host
 * data; a mutable instance property is a per-instance handle or memo of host
 * data, also listed; no method keeps a `static` variable. A new piece of state
 * fails here until it is listed with its category.
 *
 * @internal
 */
#[CoversNothing]
final class SupportHoldsNoStateTest extends TestCase
{
    use SourceFiles;

    /**
     * Static properties and the FW-016 category of each.
     */
    private const array STATIC_STATE = [
        'src/Support/DiBridgeSupport.php::$exports' => 'registration seam the composition root writes',
        'src/Support/DiBridgeSupport.php::$exportedIds' => 'registration seam the composition root writes',
        'src/Support/VersionSupport.php::$semantic' => 'cache of immutable host data (the Moodle version)',
        'src/Support/VersionSupport.php::$branch' => 'cache of immutable host data (the Moodle version)',
        'src/Support/VersionSupport.php::$build' => 'cache of immutable host data (the Moodle version)',
        'src/Support/VersionSupport.php::$bootstrapped' => 'cache of immutable host data (the Moodle version)',
    ];

    /**
     * Instance properties that are not readonly, and why each is allowed.
     */
    private const array INSTANCE_STATE = [
        'src/Support/EventSupport.php::$cachedEvents' => 'per-instance memo of the host event list',
        'src/Support/PluginSupport.php::$manager' => 'per-instance handle of the host plugin manager',
    ];

    #[Test]
    public function staticPropertiesAreTheClosedList(): void
    {
        self::assertSame(array_keys(self::STATIC_STATE), $this->state()['static']);
    }

    #[Test]
    public function mutableInstancePropertiesAreTheClosedList(): void
    {
        self::assertSame(array_keys(self::INSTANCE_STATE), $this->state()['mutable']);
    }

    #[Test]
    public function noMethodKeepsAStaticVariable(): void
    {
        self::assertSame([], $this->state()['function']);
    }

    /**
     * @return array{static: list<string>, mutable: list<string>, function: list<string>}
     */
    private function state(): array
    {
        $state = ['static' => [], 'mutable' => [], 'function' => []];
        $scanned = 0;

        foreach (self::sources() as $path => $code) {
            if (!str_starts_with($path, 'src/Support/')) {
                continue;
            }

            ++$scanned;
            $tokens = PhpToken::tokenize($code);
            $depth = 0;

            foreach ($tokens as $index => $token) {
                if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                    ++$depth;

                    continue;
                }

                if ($token->text === '}') {
                    --$depth;

                    continue;
                }

                if (!$token->is(T_VARIABLE)) {
                    continue;
                }

                $modifiers = $this->modifiersBefore($tokens, $index);

                if ([] === $modifiers) {
                    continue;
                }

                $name = $path . '::' . $token->text;

                if ($depth >= 2) {
                    if (in_array(T_STATIC, $modifiers, true)) {
                        $state['function'][] = $name;
                    }

                    continue;
                }

                if (in_array(T_STATIC, $modifiers, true)) {
                    $state['static'][] = $name;
                } elseif (!in_array(T_READONLY, $modifiers, true)) {
                    $state['mutable'][] = $name;
                }
            }
        }

        self::assertGreaterThan(30, $scanned, 'no Support source found: the scan is broken');

        return $state;
    }

    /**
     * Modifier tokens of a declaration, read back over its type.
     *
     * @param list<PhpToken> $tokens
     *
     * @return list<int>
     */
    private function modifiersBefore(array $tokens, int $index): array
    {
        $modifiers = [];
        $type = [T_WHITESPACE, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_CALLABLE, T_COMMENT, T_DOC_COMMENT];

        for ($i = $index - 1; $i >= 0; --$i) {
            $token = $tokens[$i];

            if ($token->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_READONLY, T_VAR])) {
                $modifiers[] = $token->id;

                continue;
            }

            if ($token->is($type) || in_array($token->text, ['?', '|', '&'], true)) {
                continue;
            }

            break;
        }

        return $modifiers;
    }
}
