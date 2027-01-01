<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Form;

use InvalidArgumentException;
use Middag\Framework\Form\FieldFactory;
use Middag\Moodle\Form\ConditionScript;
use Middag\Ui\Condition\Condition;
use Middag\Ui\Form\FieldConstraints;
use Middag\Ui\Form\FieldDefinition;
use Middag\Ui\Shared\Enum\ConditionOperator;
use Middag\Ui\Shared\Enum\FieldType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * The script that applies the conditions in a page of Moodle: it answers the
 * cases of `middag-io/test-cases` that the server and `@middag-io/react`
 * answer, run by Node. What it does with the page is in `MformPageTest`.
 *
 * @internal
 */
#[CoversClass(ConditionScript::class)]
final class ConditionScriptTest extends TestCase
{
    /** As a browser before Chrome 112, Firefox 116 and Safari 17. */
    private const string WITHOUT_THE_V_FLAG = <<<'JS'
        const Native = RegExp;
        globalThis.RegExp = function (pattern, flags = '') {
            if (flags.includes('v')) {
                throw new SyntaxError('Invalid flags');
            }
            return new Native(pattern, flags);
        };

        JS;

    /**
     * @param list<array{0: array<string, mixed>, 1: array<string, mixed>, 2: bool}> $steps
     */
    #[Test]
    #[DataProvider('cases')]
    public function theScriptAnswersThePublicCases(array $steps): void
    {
        self::assertSame(array_column($steps, 2), self::answers($steps));
    }

    /**
     * @param list<array{0: array<string, mixed>, 1: array<string, mixed>, 2: bool}> $steps
     */
    #[Test]
    #[DataProvider('cases')]
    public function aBrowserWithoutTheVFlagAnswersTheSame(array $steps): void
    {
        self::assertSame(array_column($steps, 2), self::answers($steps, self::WITHOUT_THE_V_FLAG));
    }

    /**
     * @return iterable<string, array{list<array{0: array<string, mixed>, 1: array<string, mixed>, 2: bool}>}>
     */
    public static function cases(): iterable
    {
        $file = dirname(__DIR__, 2) . '/vendor/middag-io/test-cases/cases/forms-cases.json';
        $cases = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['cases'];
        $found = 0;

        foreach ($cases as $case) {
            $steps = [];

            foreach ($case['steps'] as $step) {
                if ($step['op'] === 'condition') {
                    $condition = new Condition($step['field'], ConditionOperator::from($step['is']), $step['value']);
                    $steps[] = [ConditionScript::condition($condition), $step['values'], $step['expect']['holds']];
                }
            }

            if ($steps !== []) {
                ++$found;

                yield $case['name'] => [$steps];
            }
        }

        self::assertGreaterThanOrEqual(9, $found, 'the package has the cases of the conditions');
    }

    /**
     * What the `v` flag and the `u` flag read apart is not read by the second one.
     */
    #[Test]
    #[TestWith(['[\w&&\d]', '&'])]
    #[TestWith(['[\w&&\d]', '5'])]
    #[TestWith(['[!--b]', '#'])]
    #[TestWith(['a[^x&&y]', 'a&'])]
    #[TestWith(['[\]&&\d]', '5'])]
    public function anOperationBetweenSetsNeverHoldsWithoutTheVFlag(string $pattern, string $value): void
    {
        self::assertSame([false], self::answers([self::pattern($pattern, $value)], self::WITHOUT_THE_V_FLAG));
    }

    #[Test]
    #[TestWith(['a&&b--c', 'a&&b--c'])]
    #[TestWith(['\[&&\]', '[&&]'])]
    #[TestWith(['[a]--[b]', 'a--b'])]
    #[TestWith(['^[\&\&\!\#\%\,\:\;\<\=\>\@\`\~]{12}$', '&!#%,:;<=>@`'])]
    #[TestWith(['^[\\\&]{2}$', '\&'])]
    public function twoSignsOutOfAClassAreTextInEveryBrowser(string $pattern, string $value): void
    {
        $steps = [self::pattern($pattern, $value)];

        self::assertSame([[true], [true]], [self::answers($steps), self::answers($steps, self::WITHOUT_THE_V_FLAG)]);
    }

    /**
     * The server refuses these when the field is built, so a form has none of
     * them. This only says what the script does with one that comes from elsewhere.
     */
    #[Test]
    public function whatOnlyTheVFlagReadsNeverHoldsWithoutIt(): void
    {
        $steps = [self::pattern('^[\q{abc}]$', 'abc'), self::pattern('^\p{RGI_Emoji}$', "\u{1F44D}\u{1F3FD}"), self::pattern('^[[a-z]]$', 'a')];

        self::assertSame([true, true, true], self::answers($steps));
        self::assertSame([false, false, false], self::answers($steps, self::WITHOUT_THE_V_FLAG));
        // It is of the engine, and not of the flag.
        $steps = [self::pattern('(?i:a)b', 'Ab')];
        self::assertSame(self::answers($steps), self::answers($steps, self::WITHOUT_THE_V_FLAG));
    }

    #[Test]
    #[TestWith([FieldType::Date])]
    #[TestWith([FieldType::DateTime])]
    #[TestWith([FieldType::Duration])]
    #[TestWith([FieldType::File])]
    public function aConditionOverAFieldOfManyBoxesIsRefused(FieldType $type): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The field "note" has a condition over "since", which Moodle draws in more than one box (' . $type->value . '). Make the condition read a checkbox or a list that says the same, or draw this form with the Inertia renderer.');

        ConditionScript::fields([self::field('since', $type), self::field('note', FieldType::Text, [new Condition('since', ConditionOperator::Exists, null)])], []);
    }

    #[Test]
    #[TestWith([FieldType::Tags, null, 'list'])]
    #[TestWith([FieldType::Autocomplete, 'a', 'text'])]
    #[TestWith([FieldType::Autocomplete, ['a', 'b'], 'list'])]
    #[TestWith([FieldType::NativeSelect, 'a', 'text'])]
    public function aFieldOfManyIsReadAsAList(FieldType $type, mixed $held, string $kind): void
    {
        $fields = ConditionScript::fields([self::field('many', $type), self::field('note', FieldType::Text, [new Condition('many', ConditionOperator::Empty, null)])], ['many' => $held]);

        self::assertSame($kind, $fields[0]['kind']);
    }

    #[Test]
    public function aFormWithNoConditionHasNoScript(): void
    {
        self::assertSame([], ConditionScript::fields([self::field('since', FieldType::Date), self::field('note')], ['note' => 'x']));
    }

    #[Test]
    public function theLastConditionOfAKindCountsAndAFixedFieldKeepsItsValue(): void
    {
        $fields = ConditionScript::fields([
            self::field('kind', FieldType::Text, [], ['readonly' => true], 'a'),
            self::field('note', FieldType::Text, [
                new Condition('kind', ConditionOperator::Eq, 'a', Condition::KIND_REQUIRED_WHEN),
                new Condition('kind', ConditionOperator::In, [1, true], Condition::KIND_REQUIRED_WHEN),
            ]),
        ], ['note' => 'kept']);

        self::assertSame(['name' => 'kind', 'kind' => 'text', 'when' => [], 'fixed' => 'a'], $fields[0]);
        self::assertSame(['requiredWhen' => ['field' => 'kind', 'operator' => 'in', 'value' => ['1', 'true']]], $fields[1]['when']);
        self::assertTrue($fields[1]['held']);
        self::assertSame(ConditionScript::row(1), $fields[1]['row']);
    }

    #[Test]
    public function aNumberWithSpacesIsANumber(): void
    {
        $this->theScriptAnswersThePublicCases([[ConditionScript::condition(new Condition('age', ConditionOperator::Gt, 4)), ['age' => ' 5 '], true]]);
    }

    #[Test]
    public function aFixedFieldWithNoValueIsEmptyAsOneOfItsType(): void
    {
        $types = [FieldType::Checkbox, FieldType::Int, FieldType::Float, FieldType::Multiselect, FieldType::Text];
        $fields = array_map(static fn (FieldType $type): FieldDefinition => self::field('f_' . $type->value, $type, [], ['readonly' => true]), $types);
        $fields[] = self::field('note', FieldType::Text, [new Condition('f_int', ConditionOperator::Exists, null)]);

        self::assertSame([false, null, null, [], ''], array_slice(array_map(static fn (array $field): mixed => $field['fixed'] ?? null, ConditionScript::fields($fields, [])), 0, 5));
    }

    #[Test]
    public function aPickerWithManySavedRecordsIsAList(): void
    {
        $kinds = [];

        foreach ([[11], [11, 12]] as $saved) {
            $picker = FieldFactory::entityPicker('student')->source('fixture/students')->saved(...$saved)->toDefinition();
            $kinds[] = ConditionScript::fields([$picker, self::field('note', FieldType::Text, [new Condition('student', ConditionOperator::Exists, null)])], [])[0]['kind'];
        }

        self::assertSame(['text', 'list'], $kinds);
    }

    #[Test]
    public function nothingOfAValueEndsTheScript(): void
    {
        $script = ConditionScript::for(['label' => '<!--<script></script>']);

        self::assertStringNotContainsString('<!--', $script);
        self::assertStringNotContainsString('script>', $script);
    }

    /**
     * @param list<array{0: array<string, mixed>, 1: array<string, mixed>, 2?: bool}> $steps
     *
     * @return list<bool>
     */
    private static function answers(array $steps, string $before = ''): array
    {
        $code = $before . ConditionScript::HOLDS . "\nconst steps = JSON.parse(process.argv[1]);\n"
            . 'console.log(JSON.stringify(steps.map(([condition, values]) => holds(condition, values))));';
        $node = new Process(['node', '-e', $code, json_encode(array_map(static fn (array $step): array => [$step[0], (object) $step[1]], $steps), JSON_THROW_ON_ERROR)]);
        $node->mustRun();

        return json_decode($node->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private static function pattern(string $pattern, string $value): array
    {
        return [ConditionScript::condition(new Condition('f', ConditionOperator::Matches, $pattern)), ['f' => $value]];
    }

    /**
     * @param list<Condition>      $conditions
     * @param array<string, mixed> $attributes
     */
    private static function field(string $name, FieldType $type = FieldType::Text, array $conditions = [], array $attributes = [], mixed $default = null): FieldDefinition
    {
        return new FieldDefinition($name, $type, $name, null, $default, new FieldConstraints(), $attributes, $conditions, []);
    }
}
