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
use Middag\Framework\Form\AbstractForm;
use Middag\Framework\Form\Contract\FormValidatorInterface;
use Middag\Framework\Form\FieldFactory;
use Middag\Moodle\Form\MformFieldMapper;
use Middag\Moodle\Form\MformRenderer;
use Middag\Ui\Block\Contract\LayoutElementInterface;
use Middag\Ui\Form\Contract\FieldInterface;
use Middag\Ui\Form\Contract\FormInterface;
use Middag\Ui\Form\Contract\FormRendererInterface;
use Middag\Ui\Form\FieldConstraints;
use Middag\Ui\Form\FieldDefinition;
use Middag\Ui\Form\FieldMessage;
use Middag\Ui\Form\FormState;
use Middag\Ui\Shared\Enum\ConditionOperator;
use Middag\Ui\Shared\Enum\FieldType;
use Middag\Ui\Shared\Enum\RenderTarget;
use moodleform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Test MformRenderer.
 *
 * Iterates the form schema (recursing into layout children), maps each field to
 * an mform spec, builds an anonymous moodleform and captures its rendered HTML.
 * moodleform/MoodleQuickForm come from tests/stubs/formslib.php, reached by
 * pointing $CFG->libdir at tests/stubs before the class autoloads.
 *
 * @internal
 */
#[CoversClass(MformRenderer::class)]
final class MformRendererCoverageTest extends TestCase
{
    protected function setUp(): void
    {
        // MformRenderer require_once's $CFG->libdir . '/formslib.php' at file
        // scope; point it at the stub before the class is referenced below.
        $GLOBALS['CFG'] ??= new stdClass();
        $GLOBALS['CFG']->libdir = __DIR__ . '/../stubs';
    }

    #[Test]
    public function targetIsHtml(): void
    {
        $this->assertSame(RenderTarget::Html, MformRenderer::target());
    }

    #[Test]
    public function rendersFormWalkingLayoutChildrenAndCapturesHtml(): void
    {
        $renderer = new MformRenderer(new MformFieldMapper());

        // A SELECT nested inside a layout element, plus a top-level MULTISELECT —
        // together they exercise options, element_args, setType, setDefault,
        // addRule in the anonymous moodleform definition().
        $nestedField = $this->fieldNode(
            $this->fieldDefinition(FieldType::Select, 'category', required: true, options: ['a' => 'A'])
        );
        $topField = $this->fieldNode(
            $this->fieldDefinition(FieldType::Multiselect, 'tags', options: ['x' => 'X'])
        );

        $layout = $this->createMock(LayoutElementInterface::class);
        $layout->method('children')->willReturn([$nestedField]);

        // Values populate set_data(); errors exercise both the array (imploded)
        // and string branches of setElementError().
        $state = new FormState(
            ['category' => 'a'],
            ['category' => ['too short', 'invalid'], 'tags' => 'required'],
        );

        $form = $this->createMock(FormInterface::class);
        $form->method('schema')->willReturn([$layout, $topField]);
        $form->method('state')->willReturn($state);

        $output = $renderer->render($form);

        $this->assertSame(RenderTarget::Html, $output->target);
        $this->assertStringContainsString('rendered', $output->body);
        $this->assertStringContainsString('<span class="error" data-field="category">too short invalid</span>', $output->body);
        $this->assertStringContainsString('<span class="error" data-field="tags">required</span>', $output->body);
    }

    #[Test]
    public function aFieldWithAConditionTakesTheScriptToThePage(): void
    {
        [$scripts, $html] = $this->pageOf($this->conditionForm(true, false));

        $this->assertCount(1, $scripts);
        $this->assertStringContainsString('"row":"middag-field-1"', $scripts[0]);
        $this->assertStringContainsString('"label":"text:Name"', $scripts[0]);
        $this->assertSame([], $html);
    }

    #[Test]
    public function aFormThatErasesItsHiddenFieldsSaysIt(): void
    {
        [, $html] = $this->pageOf($this->conditionForm(true, true));

        $this->assertCount(1, $html);
        $this->assertStringStartsWith('<div data-middag-emptied aria-live="polite">', $html[0][1]);
        $this->assertStringContainsString('Saving empties fields that are not shown', $html[0][1]);
    }

    #[Test]
    public function aFormWithNoConditionHasNoScriptAndNoNotice(): void
    {
        $this->assertSame([[], []], $this->pageOf($this->conditionForm(false, true)));
    }

    #[Test]
    public function showsTheMessageOfAStructuredFieldMessage(): void
    {
        $state = new FormState([], [
            'email' => new FieldMessage('Not a valid email.', 'validation.email', 'validators'),
            'name' => ['message' => 'Too short.', 'key' => 'validation.length', 'domain' => 'validators', 'params' => ['min' => 3]],
        ]);

        $output = $this->renderState($state);

        $this->assertStringContainsString('<span class="error" data-field="email">Not a valid email.</span>', $output);
        $this->assertStringContainsString('<span class="error" data-field="name">Too short.</span>', $output);
    }

    #[Test]
    public function joinsStructuredFieldMessagesInsideAList(): void
    {
        $state = new FormState([], [
            'tags' => [
                'Too many tags.',
                new FieldMessage('Tags must be unique.', 'validation.unique', 'validators', ['limit' => 3]),
                ['message' => 'Tag too long.', 'key' => 'validation.length', 'domain' => 'validators'],
            ],
        ]);

        $output = $this->renderState($state);

        $this->assertStringContainsString(
            '<span class="error" data-field="tags">Too many tags. Tags must be unique. Tag too long.</span>',
            $output,
        );
    }

    #[Test]
    public function theListIsAlwaysInItsPlaceAndWhatTheRecordHoldsIsMarked(): void
    {
        $form = $this->createStub(FormInterface::class);
        $form->method('schema')->willReturn([
            FieldFactory::select('kind')->options(['a' => 'A'])->saved('<b>old</b>'),
            FieldFactory::entityPicker('owner')->source('shop/students')->scope(['school' => 77]),
            FieldFactory::radio('size')->options(['s' => 'Small', 'l' => 'Large'])->saved('xl'),
            FieldFactory::radio('none'),
        ]);
        $form->method('state')->willReturn(new FormState(['kind' => '<b>old</b>', 'owner' => 9]));

        (new MformRenderer(new MformFieldMapper()))->render($form);

        $gone = ' (' . get_string('notavailable') . ')';
        $this->assertSame([
            ['select', 'kind', 'Kind', ['a' => 'A', '<b>old</b>' => '&lt;b&gt;old&lt;/b&gt;' . $gone]],
            ['autocomplete', 'owner', 'Owner', [9 => '9']],
            ['html', '<input type="hidden" name="size" value="">'],
            ['radio', 'size', 'Size', 'Small', 's'],
            ['radio', 'size', '', 'Large', 'l'],
            ['radio', 'size', '', 'xl' . $gone, 'xl'],
        ], moodleform::$shown?->elements);
    }

    #[Test]
    public function anEmptyPickerStillSendsTheList(): void
    {
        $form = $this->createStub(FormInterface::class);
        $form->method('schema')->willReturn([FieldFactory::entityPicker('owner')->source('shop/students')]);
        $form->method('state')->willReturn(new FormState());

        (new MformRenderer(new MformFieldMapper()))->render($form);

        $this->assertSame([['autocomplete', 'owner', 'Owner', []]], moodleform::$shown?->elements);
    }

    /**
     * The same in a real Moodle is in `tests/Integration/EveryFieldTest`.
     */
    #[Test]
    public function aYearThatMoodleDoesNotOfferIsInTheList(): void
    {
        $form = $this->timeForm(
            new FormState(['near' => '2060-01-01', 'far' => '9999-12-31', 'inside' => '2027-03-09', 'refused' => '2060-02-31'], ['refused' => 'no such day']),
            FieldFactory::date('near'),
            FieldFactory::date('far'),
            FieldFactory::date('inside'),
            FieldFactory::date('refused'),
            FieldFactory::date('by_default')->default('1000-01-01'),
        );
        (new MformRenderer(new MformFieldMapper()))->render($form);
        $shown = moodleform::$shown;

        $options = [];

        foreach ($shown->elements as [, $name, , $given]) {
            $options[$name] = array_diff_key($given, ['optional' => 0]);
        }

        self::assertSame(['near' => ['stopyear' => 2060], 'far' => [], 'inside' => [], 'refused' => ['stopyear' => 2060], 'by_default' => []], $options);
        self::assertSame(['far' => ['year 9999 9999', 'calendar hidden'], 'by_default' => ['year 1000 1000', 'calendar hidden']], $shown->years);
    }

    #[Test]
    public function aValueOfTheRecordThatCannotBeReadNamesTheField(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/^The field "starts" has a value that the form cannot read\. Give a date as/');

        (new MformRenderer(new MformFieldMapper()))->render($this->timeForm(new FormState(['starts' => '09/03/2027']), FieldFactory::date('starts')));
    }

    /**
     * A field that a condition hides is not validated, so it has no error of its own.
     */
    #[Test]
    public function whatThePersonSentAndCannotBeReadIsNotAnErrorOfTheRecord(): void
    {
        $renderer = new MformRenderer(new MformFieldMapper());
        $values = ['hidden_one' => '2027-03-14T02:30 America/New_York'];
        $field = FieldFactory::datetime('hidden_one');

        self::assertStringContainsString('rendered', $renderer->render($this->timeForm(new FormState($values, ['email' => 'no']), $field))->body);

        $_POST['_qf__middag_form'] = '1';

        try {
            self::assertStringContainsString('rendered', $renderer->render($this->timeForm(new FormState($values), $field))->body);
        } finally {
            unset($_POST['_qf__middag_form']);
        }
    }

    #[Test]
    public function rendersEmptyFormWithoutValuesOrErrors(): void
    {
        $renderer = new MformRenderer(new MformFieldMapper());

        $form = $this->createMock(FormInterface::class);
        $form->method('schema')->willReturn([]);
        $form->method('state')->willReturn(new FormState());

        $output = $renderer->render($form);

        $this->assertStringContainsString('rendered', $output->body);
    }

    #[Test]
    public function implementsFormRendererInterface(): void
    {
        $this->assertInstanceOf(FormRendererInterface::class, new MformRenderer(new MformFieldMapper()));
    }

    /**
     * The scripts that go to the page of a form, and what the form has that is not a field.
     *
     * @return array{list<string>, list<array<int, mixed>>}
     */
    private function pageOf(FormInterface $form): array
    {
        $page = $GLOBALS['PAGE'] ?? null;
        $output = $GLOBALS['OUTPUT'] ?? null;
        $requires = new class {
            /** @var list<string> */
            public array $scripts = [];

            public function js_amd_inline(string $code): void
            {
                $this->scripts[] = $code;
            }
        };
        $GLOBALS['PAGE'] = (object) ['requires' => $requires];
        $GLOBALS['OUTPUT'] = new class {
            public function pix_icon(string $pix, string $alt): string
            {
                return '<i class="' . $pix . '"></i>' . $alt;
            }
        };

        try {
            (new MformRenderer(new MformFieldMapper()))->render($form);
        } finally {
            $GLOBALS['PAGE'] = $page;
            $GLOBALS['OUTPUT'] = $output;
        }

        return [$requires->scripts, array_values(array_filter(moodleform::$shown->elements ?? [], static fn (array $element): bool => $element[0] === 'html'))];
    }

    /** A form as the ones of a plugin, on a framework that asks whether the hidden fields are erased. */
    private function conditionForm(bool $conditional, bool $erases): FormInterface
    {
        return new class($this->createStub(FormValidatorInterface::class), $conditional, $erases) extends AbstractForm {
            public function __construct(FormValidatorInterface $validator, private readonly bool $conditional, private readonly bool $erases)
            {
                parent::__construct($validator);
            }

            public function schema(): array
            {
                $name = FieldFactory::text('name');

                return [FieldFactory::checkbox('company'), $this->conditional ? $name->visibleWhen('company', ConditionOperator::Truthy, null) : $name];
            }

            public function erasesHiddenFields(): bool
            {
                return $this->erases;
            }
        };
    }

    private function timeForm(FormState $state, FieldInterface ...$fields): FormInterface
    {
        $form = self::createStub(FormInterface::class);
        $form->method('schema')->willReturn(array_values($fields));
        $form->method('state')->willReturn($state);

        return $form;
    }

    private function renderState(FormState $state): string
    {
        $form = $this->createMock(FormInterface::class);
        $form->method('schema')->willReturn([]);
        $form->method('state')->willReturn($state);

        return (new MformRenderer(new MformFieldMapper()))->render($form)->body;
    }

    private function fieldDefinition(FieldType $type, string $name, bool $required = false, array $options = []): FieldDefinition
    {
        return new FieldDefinition(
            $name,
            $type,
            'Label ' . $name,
            null,
            'default_' . $name,
            new FieldConstraints(required: $required),
            [],
            [],
            $options,
        );
    }

    private function fieldNode(FieldDefinition $def): FieldInterface
    {
        $field = $this->createMock(FieldInterface::class);
        $field->method('toDefinition')->willReturn($def);

        return $field;
    }
}
