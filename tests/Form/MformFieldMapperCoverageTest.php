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

use Middag\Framework\Form\ChoiceContext;
use Middag\Framework\Form\Contract\EntitySourceInterface;
use Middag\Framework\Form\EntitySourceRegistry;
use Middag\Framework\Form\FieldFactory;
use Middag\Framework\Translation\MissingTexts;
use Middag\Framework\Translation\ScreenText;
use Middag\Moodle\Form\MformFieldMapper;
use Middag\Moodle\Runtime\MoodleHostContext;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use Middag\Moodle\Translation\MoodleTranslator;
use Middag\Ui\Form\FieldConstraints;
use Middag\Ui\Form\FieldDefinition;
use Middag\Ui\Shared\Enum\FieldType;
use Middag\Ui\Shared\ValueObject\Translatable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Test MformFieldMapper.
 *
 * Maps every UI FieldType onto a MformElementSpec (element + PARAM_* type). The
 * PARAM_* constants are defined in tests/bootstrap.php.
 *
 * @internal
 */
#[CoversClass(MformFieldMapper::class)]
final class MformFieldMapperCoverageTest extends TestCase
{
    private MformFieldMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new MformFieldMapper();
    }

    #[Test]
    #[DataProvider('fieldTypeProvider')]
    public function mapsFieldTypeToElementAndParamType(FieldType $type, string $element, ?string $paramType): void
    {
        $spec = $this->mapper->map($this->field($type));

        $this->assertSame($element, $spec->element);
        $this->assertSame($paramType, $spec->param_type);
    }

    /**
     * @return array<string, array{0: FieldType, 1: string, 2: null|string}>
     */
    public static function fieldTypeProvider(): array
    {
        return [
            'text' => [FieldType::Text, 'text', PARAM_RAW],
            'textarea' => [FieldType::Textarea, 'textarea', PARAM_RAW],
            'password' => [FieldType::Password, 'passwordunmask', PARAM_RAW],
            'email' => [FieldType::Email, 'text', PARAM_RAW],
            'url' => [FieldType::Url, 'text', PARAM_RAW],
            'int' => [FieldType::Int, 'text', PARAM_RAW],
            'float' => [FieldType::Float, 'text', PARAM_RAW],
            'select' => [FieldType::Select, 'select', PARAM_RAW],
            'native_select' => [FieldType::NativeSelect, 'select', PARAM_RAW],
            'autocomplete' => [FieldType::Autocomplete, 'autocomplete', PARAM_RAW],
            'multiselect' => [FieldType::Multiselect, 'autocomplete', PARAM_RAW],
            'tags' => [FieldType::Tags, 'autocomplete', PARAM_RAW],
            'radio' => [FieldType::Radio, 'radio', PARAM_RAW],
            'checkbox' => [FieldType::Checkbox, 'advcheckbox', PARAM_INT],
            'switch' => [FieldType::Switch, 'advcheckbox', PARAM_INT],
            'date' => [FieldType::Date, 'date_selector', null],
            'datetime' => [FieldType::DateTime, 'date_time_selector', null],
            'duration' => [FieldType::Duration, 'duration', null],
            'file' => [FieldType::File, 'filepicker', null],
            'entity_picker' => [FieldType::EntityPicker, 'autocomplete', PARAM_RAW],
            'hidden' => [FieldType::Hidden, 'hidden', PARAM_RAW],
            'static' => [FieldType::Static, 'static', null],
            'header' => [FieldType::Header, 'header', null],
            // default arm (no dedicated mform element):
            'richtext_default' => [FieldType::Richtext, 'text', PARAM_RAW],
            'otp_default' => [FieldType::Otp, 'text', PARAM_RAW],
            'time_default' => [FieldType::Time, 'text', PARAM_RAW],
            'slider_default' => [FieldType::Slider, 'text', PARAM_RAW],
        ];
    }

    #[Test]
    public function requiredFieldGetsRequiredRule(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::Text, required: true));

        $this->assertSame(['required'], $spec->rule);
    }

    #[Test]
    public function optionalFieldHasNoRule(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::Text, required: false));

        $this->assertNull($spec->rule);
    }

    #[Test]
    public function checkboxNeverGetsARuleEvenWhenRequired(): void
    {
        // CHECKBOX/SWITCH intentionally omit the rule branch.
        $spec = $this->mapper->map($this->field(FieldType::Checkbox, required: true));

        $this->assertNull($spec->rule);
    }

    #[Test]
    public function selectCarriesItsOptions(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::Select, options: ['a' => 'A', 'b' => 'B']));

        $this->assertSame(['a' => 'A', 'b' => 'B'], $spec->options);
    }

    #[Test]
    public function multiselectMarksMultipleElementArg(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::Multiselect));

        $this->assertSame(['multiple' => true], $spec->element_args);
    }

    #[Test]
    public function entityPickerForwardsAttributesAsElementArgs(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::EntityPicker, attributes: ['ajax' => 'core/search']));

        $this->assertSame(['ajax' => 'core/search'], $spec->element_args);
    }

    #[Test]
    public function aPickerSendsTheBrowserNothingThatTheServerDecided(): void
    {
        $spec = $this->mapper->map(FieldFactory::entityPicker('owner')->source('shop/students')->scope(['school' => 77])->saved(11)->maxItems(3)->toDefinition());

        $this->assertSame(['multiple' => true], $spec->element_args, 'a limit of items says that it is a list');
        $this->assertSame([11 => '11'], $spec->options);
        $this->assertSame([11 => false], $spec->kept, 'nobody was asked, so nothing is said of it');
    }

    #[Test]
    public function aPickerOfAListTakesMany(): void
    {
        $this->assertSame(['multiple' => true], $this->mapper->map(FieldFactory::entityPicker('owners')->saved(11, 12)->toDefinition())->element_args);
    }

    #[Test]
    public function theSourceGivesTheNameOfWhatAPickerHolds(): void
    {
        $source = new class implements EntitySourceInterface {
            public ?ChoiceContext $context = null;

            public function resolve(ChoiceContext $context, string $search = '', int $limit = 20): array
            {
                return [];
            }

            public function choosable(ChoiceContext $context, array $values): array
            {
                $this->context = $context;

                return [['value' => 11, 'label' => 'Ana', 'allowed' => true], ['value' => 12, 'label' => 'Rui', 'allowed' => false]];
            }
        };
        $sources = new EntitySourceRegistry();
        $sources->register('shop/students', $source);

        $spec = (new MformFieldMapper($sources))->map(FieldFactory::entityPicker('owners')->source('shop/students')->scope(['school' => 77])->saved(11, 12, 13)->toDefinition());

        $this->assertSame([11 => 'Ana', 12 => 'Rui', 13 => '13'], $spec->options);
        $this->assertSame([11 => false, 12 => true, 13 => true], $spec->kept);
        $this->assertSame(['school' => 77], $source->context?->scope);
    }

    #[Test]
    public function anEmptyChoiceOfThePersonIsNotWhatTheRecordHeld(): void
    {
        $field = FieldFactory::select('kind')->options(['' => 'None', 'a' => 'A'])->saved('old')->toDefinition();

        $this->assertSame('old', $this->mapper->map($field)->default);

        $emptied = $this->mapper->map($field, null, true);
        $this->assertNull($emptied->default);
        $this->assertSame(['', 'a', 'old'], array_keys($emptied->options), 'the person can go back to it');
    }

    /**
     * @param list<string> $saved
     * @param list<string> $kept
     */
    #[Test]
    #[TestWith(['b', [], []])]
    #[TestWith(['old', [], ['old']])]
    #[TestWith([null, ['old'], ['old']])]
    #[TestWith(['a', ['old'], ['old']])]
    #[TestWith([['a', 'older'], ['old'], ['old', 'older']])]
    #[TestWith(['', [], []])]
    #[TestWith([null, [], []])]
    public function aSelectKeepsWhatTheRecordOrTheFormHolds(mixed $current, array $saved, array $kept): void
    {
        $spec = $this->mapper->map(FieldFactory::select('kind')->options(['a' => 'A', 'b' => 'B'])->saved(...$saved)->toDefinition(), $current);

        $this->assertSame(['a', 'b', ...$kept], array_keys($spec->options));
        $this->assertSame($kept, array_keys(array_filter($spec->kept)));
    }

    #[Test]
    public function theOptionsMayBeALoaderAndSayThatOneCannotBeChosen(): void
    {
        $spec = $this->mapper->map(FieldFactory::select('kind')->optionsFrom(static fn (): array => [
            ['value' => 1, 'label' => 'One'],
            ['value' => 2, 'label' => 'Two', 'allowed' => false],
        ])->toDefinition(), 1);

        $this->assertSame([1 => 'One', 2 => 'Two'], $spec->options);
        $this->assertSame([2 => true], $spec->kept);
    }

    #[Test]
    public function aRequiredFieldOfTimeHasNoBoxThatTurnsItOff(): void
    {
        foreach ([FieldType::Date, FieldType::DateTime, FieldType::Duration] as $type) {
            $this->assertSame([['optional' => true], null], [$this->mapper->map($this->field($type))->element_args, $this->mapper->map($this->field($type))->rule]);
            $this->assertSame([['optional' => false], ['required']], [$this->mapper->map($this->field($type, required: true))->element_args, $this->mapper->map($this->field($type, required: true))->rule]);
        }
    }

    #[Test]
    public function aTagOfTheRecordIsInTheList(): void
    {
        $spec = $this->mapper->map(new FieldDefinition('tags', FieldType::Tags, 'Tags', null, null, new FieldConstraints(), [], [], []), ['one, two', 'b'], true);

        $this->assertSame(['one, two' => 'one, two', 'b' => 'b'], $spec->options);
        $this->assertSame(['one, two' => false, 'b' => false], $spec->kept, 'the renderer writes the text of these as text, and says of none that it is not available');
        $this->assertSame(['one, two', 'b'], $spec->default);
    }

    #[Test]
    public function durationWithoutUnitsOnlySaysThatItMayStayEmpty(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::Duration));

        $this->assertSame(['optional' => true], $spec->element_args);
    }

    #[Test]
    public function durationPassesItsUnitsAndDefaultUnitToTheElement(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::Duration, attributes: ['units' => [60, 3600, 86400], 'default_unit' => 3600]));

        $this->assertSame(['optional' => true, 'units' => [60, 3600, 86400], 'defaultunit' => 3600], $spec->element_args);
    }

    #[Test]
    public function durationCastsUnitsAndDropsRepeatedAndUnknownOnes(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::Duration, attributes: ['units' => ['60', 60, 0, -1, 90, 'x', 604800]]));

        $this->assertSame(['optional' => true, 'units' => [60, 604800]], $spec->element_args);
    }

    #[Test]
    public function durationDropsADefaultUnitTheElementDoesNotOffer(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::Duration, attributes: ['units' => [60, 3600], 'default_unit' => 86400]));

        $this->assertSame(['optional' => true, 'units' => [60, 3600]], $spec->element_args);
    }

    #[Test]
    public function durationDefaultUnitAloneMustBeAKnownUnit(): void
    {
        $known = $this->mapper->map($this->field(FieldType::Duration, attributes: ['default_unit' => 86400]));
        $unknown = $this->mapper->map($this->field(FieldType::Duration, attributes: ['default_unit' => 120]));

        $this->assertSame(['optional' => true, 'defaultunit' => 86400], $known->element_args);
        $this->assertSame(['optional' => true], $unknown->element_args);
    }

    #[Test]
    public function durationWithOnlyUnknownUnitsKeepsTheElementUnits(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::Duration, attributes: ['units' => [90, 7200], 'default_unit' => 3600]));

        $this->assertSame(['optional' => true, 'defaultunit' => 3600], $spec->element_args);
    }

    #[Test]
    public function labelUsesTranslatableKey(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::Text, label: Translatable::of('field.title', 'local_example')));

        $this->assertSame('field.title', $spec->label_html, 'with no translation the code shows');
    }

    #[Test]
    public function labelIsTheTextOfTheLanguageAndAValueInItIsNoHtml(): void
    {
        $GLOBALS['__middag_test_strings']['en']['local_example']['field.title'] = 'Title of {who}';
        $GLOBALS['__middag_test_get_string'] = static fn (string $id, string $component, mixed $a): string => 'Title of ' . $a->who . ' ' . $a->count;

        try {
            $spec = $this->mapper->map($this->field(FieldType::Text, label: Translatable::of('field.title', 'local_example', ['who' => 'Ana <i>', 'count' => 2])));
        } finally {
            unset($GLOBALS['__middag_test_strings'], $GLOBALS['__middag_test_get_string']);
        }

        $this->assertSame('Title of Ana &lt;i&gt; 2', $spec->label_html);
    }

    #[Test]
    public function theLogSaysOnceWhichLabelHasNoTranslation(): void
    {
        $logger = new RecordingLogger();
        RecordingLogger::$records = [];
        $mapper = new MformFieldMapper(null, new ScreenText(new MoodleTranslator(new MoodleHostContext('local_example')), null, new MissingTexts($logger)));

        $mapper->map($this->field(FieldType::Text, label: Translatable::of('field.title', 'local_example')));
        $mapper->map($this->field(FieldType::Text, label: Translatable::of('field.title', 'local_example')));

        $this->assertCount(1, RecordingLogger::$records);
    }

    #[Test]
    public function labelUsesRawStringWhenProvided(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::Text, label: 'Explicit Label'));

        $this->assertSame('Explicit Label', $spec->label_html);
    }

    #[Test]
    public function labelFallsBackToHumanisedNameWhenEmpty(): void
    {
        $spec = $this->mapper->map($this->field(FieldType::Text, name: 'user_full_name', label: ''));

        $this->assertSame('User full name', $spec->label_html);
    }

    private function field(
        FieldType $type,
        string $name = 'fld',
        string|Translatable|null $label = 'My Label',
        mixed $default = null,
        bool $required = false,
        array $options = [],
        array $attributes = [],
    ): FieldDefinition {
        return new FieldDefinition(
            $name,
            $type,
            $label,
            null,
            $default,
            new FieldConstraints(required: $required),
            $attributes,
            [],
            $options,
        );
    }
}
