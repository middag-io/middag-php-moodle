<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Form;

// THIS file and ONLY this file in the form subsystem may reference moodleform.
// File-scope host-library include: runs at autoload, before any test's coverage window.
// @codeCoverageIgnoreStart
global $CFG;

require_once $CFG->libdir . '/formslib.php';
// @codeCoverageIgnoreEnd

use HTML_QuickForm_element;
use Middag\Framework\Form\AbstractForm;
use Middag\Ui\Block\Contract\LayoutElementInterface;
use Middag\Ui\Form\Contract\FieldInterface;
use Middag\Ui\Form\Contract\FormInterface;
use Middag\Ui\Form\Contract\FormRendererInterface;
use Middag\Ui\Form\FieldDefinition;
use Middag\Ui\Form\FieldMessage;
use Middag\Ui\Form\FileValue;
use Middag\Ui\Shared\Enum\RenderTarget;
use Middag\Ui\Shared\ValueObject\RendererOutput;
use moodleform;
use MoodleQuickForm_group;

/**
 * Moodle-native (mform) form renderer adapter.
 *
 * Iterates the form schema, delegates field mapping to MformFieldMapper,
 * builds an anonymous moodleform subclass, captures its HTML output and
 * returns a RendererOutput::html(). The conditions of the fields go to a script
 * of the page ({@see ConditionScript}).
 *
 * @internal
 */
final readonly class MformRenderer implements FormRendererInterface
{
    public function __construct(private MformFieldMapper $mapper) {}

    /** {@inheritdoc} */
    public static function target(): RenderTarget
    {
        return RenderTarget::Html;
    }

    /** {@inheritdoc} */
    public function render(FormInterface $form): RendererOutput
    {
        $state = $form->state();
        $state_values = $state->values();
        $mapper = $this->mapper;

        // Collect mform_element_specs from the schema in document order.
        $specs = [];
        $times = [];
        $years = [];
        $definitions = [];
        foreach ($this->walk($form->schema()) as $item) {
            if ($item instanceof FieldInterface) {
                $definition = $item->toDefinition();
                $definitions[] = $definition;

                if (TimeBoxes::has($definition->type)) {
                    $times[$definition->name] = $definition->type;
                }

                $spec = $mapper->map($definition, $state_values[$definition->name] ?? null, array_key_exists($definition->name, $state_values));
                $specs[] = $spec;

                if (isset($times[$definition->name])) {
                    $years[$definition->name] = $spec->default;
                }
            }
            // LayoutElementInterface nodes (section / group) do not produce
            // separate mform calls here; walk() recurses into their children.
        }

        // A field that a condition hides has no error, also when the person sent something that cannot be read.
        $sent = $state->errors() !== [] || isset($_POST['_qf__' . StandardFormResolver::FORM]);

        foreach ($times as $name => $type) {
            if (array_key_exists($name, $state_values)) {
                $state_values[$name] = $mapper->time($type, $name, $state_values[$name], $sent);
                $years[$name] = $state_values[$name] ?? TimeBoxes::monthOf($state->values()[$name]);
            }

            $years[$name] = TimeBoxes::years($type, $years[$name]);
        }

        // Moodle's file field takes the number of the draft area, and shows what is in it.
        $state_values = array_map(static fn (mixed $value): mixed => $value instanceof FileValue ? (int) $value->uploadToken : $value, $state_values);

        $state_errors = $this->errorTexts($state->errors());

        $fields = ConditionScript::fields($definitions, $state_values);
        $rows = array_filter(array_map(static fn (array $field): ?string => $field['row'] ?? null, $fields));
        $mark = bin2hex(random_bytes(8));
        $emptied = $fields !== [] && $form instanceof AbstractForm && $form->erasesHiddenFields();
        $notice = $emptied ? $this->notice() : '';

        // Build an anonymous moodleform that applies the collected specs.
        $mform_instance = new class(null, ['specs' => $specs, 'state_values' => $state_values, 'state_errors' => $state_errors, 'rows' => $rows, 'notice' => $notice, 'years' => $years], 'post', '', ['data-middag-conditions' => $mark]) extends moodleform {
            /** The class of the row that is being added, for a field with a condition. */
            private string $row = '';

            public function definition(): void
            {
                $mform = $this->_form;
                $params = $this->_customdata;

                /** @var MformElementSpec $spec */
                foreach ($params['specs'] as $index => $spec) {
                    $this->row = $params['rows'][$index] ?? '';
                    $options = $spec->options;

                    foreach ($spec->kept as $value => $gone) {
                        // Moodle writes the text of an option as HTML, and this one comes from the record.
                        $options[$value] = s((string) $options[$value]) . ($gone ? ' (' . s(get_string('notavailable')) . ')' : '');
                    }

                    if ($spec->element === 'radio') {
                        // Moodle has one element for each option.
                        $label = $spec->label_html;
                        // A browser sends nothing of a radio with no choice, and the server would not
                        // know that it is empty: a field that depends on it would seem to be shown.
                        if ($options !== []) {
                            $this->add(['html', '<input type="hidden" name="' . s($spec->name) . '" value="">']);
                        }

                        foreach ($options as $value => $text) {
                            $this->add(['radio', $spec->name, $label, $text, $value]);
                            $label = '';
                        }

                        if ($options === []) {
                            continue;
                        }
                    } else {
                        $args = [$spec->element, $spec->name, $spec->label_html];
                        // The list has its own place: without it Moodle takes the next argument for the options.
                        if ($options !== [] || in_array($spec->element, ['select', 'autocomplete'], true)) {
                            $args[] = $options;
                        }
                        $element_args = $spec->element_args + ($params['years'][$spec->name]['options'] ?? []);
                        if ($element_args !== []) {
                            $args[] = $element_args;
                        }
                        $this->add($args);
                    }

                    if ($spec->param_type !== null) {
                        $mform->setType($spec->name, $spec->param_type);
                    }
                    if ($spec->default !== null) {
                        $mform->setDefault($spec->name, $spec->default);
                    }
                    if ($spec->rule !== null) {
                        $mform->addRule($spec->name, null, $spec->rule[0]);
                    }
                }

                if ($params['notice'] !== '') {
                    $this->row = '';
                    $this->add(['html', $params['notice']]);
                }

                // Apply per-field errors from form_state (already reduced to text).
                foreach ($params['state_errors'] as $field => $msg) {
                    $mform->setElementError($field, $msg);
                }

                // Populate existing values.
                if ($params['state_values'] !== []) {
                    $this->set_data((object) $params['state_values']);
                }

                foreach ($params['years'] as $field => $years) {
                    if ($years['alone'] === null) {
                        continue;
                    }

                    /** @var MoodleQuickForm_group $boxes */
                    $boxes = $mform->getElement($field);

                    foreach ($boxes->getElements() as $box) {
                        if ($box->getName() === 'year') {
                            $box->addOption((string) $years['alone'], (string) $years['alone']);
                        } elseif ($box->getName() === 'calendar') {
                            // It finds a year by its place in the list, and would leave this field with none.
                            $box->updateAttributes(['hidden' => 'hidden']);
                        }
                    }
                }
            }

            /**
             * The name that Moodle writes in the page. Its own is made from the
             * name of the class, which this one does not have.
             */
            protected function get_form_identifier(): string
            {
                return StandardFormResolver::FORM;
            }

            /**
             * @param list<mixed> $arguments
             */
            private function add(array $arguments): void
            {
                $element = $this->_form->addElement(...$arguments);

                if ($this->row !== '' && $element instanceof HTML_QuickForm_element) {
                    // Moodle writes this one on the row, and not on the control.
                    $element->updateAttributes(['parentclass' => $this->row]);
                }
            }
        };

        ob_start();
        $mform_instance->display();
        $html = ob_get_clean() ?: '';

        if ($fields !== []) {
            $this->follow($mark, $fields, $definitions);
        }

        return RendererOutput::html(RenderTarget::Html, $html);
    }

    /**
     * Put the script that applies the conditions in the page.
     *
     * @param list<array{name: string, kind: string, when: array<string, array{field: string, operator: string, value: list<string>|string}>, fixed?: mixed, row?: string, required?: bool, held?: bool}> $fields
     * @param list<FieldDefinition>                                                                                                                                                                       $definitions
     */
    private function follow(string $mark, array $fields, array $definitions): void
    {
        global $OUTPUT, $PAGE;

        foreach ($definitions as $index => $definition) {
            $fields[$index]['label'] = html_to_text($this->mapper->label($definition), 0, false);
        }

        // The sign that Moodle puts beside a field that is required.
        $required = '<div class="text-danger" title="' . s(get_string('required')) . '" aria-hidden="true">' . $OUTPUT->pix_icon('req', '') . '</div>';

        $PAGE->requires->js_amd_inline(ConditionScript::for(['form' => $mark, 'fields' => $fields, 'required' => $required]));
    }

    /**
     * What the person reads before saving empties a field that is hidden. The
     * script fills the list, and shows the notice while it has something.
     */
    private function notice(): string
    {
        return '<div data-middag-emptied aria-live="polite"><div class="alert alert-warning" hidden><strong>'
            . s($this->mapper->text('middag_form_emptied_title', 'Saving empties fields that are not shown'))
            . '</strong><p>'
            . s($this->mapper->text('middag_form_emptied_text', 'Another answer hides them, and what was saved in them is taken out when you save. Change that answer back to keep it.'))
            . '</p><ul></ul></div></div>';
    }

    /**
     * Reduce each field's error to the text mform shows.
     *
     * A structured message ({@see FieldMessage} or its serialized array) shows
     * its server-resolved `message`; a list joins its messages with a space.
     *
     * @param array<string, array{message: string, key: string, domain: string, params?: array<string, mixed>}|FieldMessage|list<array{message: string, key: string, domain: string, params?: array<string, mixed>}|FieldMessage|string>|string> $errors
     *
     * @return array<string, string>
     */
    private function errorTexts(array $errors): array
    {
        $texts = [];

        foreach ($errors as $field => $error) {
            if (is_array($error) && array_is_list($error)) {
                $parts = [];

                foreach ($error as $one) {
                    $parts[] = self::messageText($one);
                }

                $texts[$field] = implode(' ', $parts);

                continue;
            }

            $texts[$field] = self::messageText($error);
        }

        return $texts;
    }

    /**
     * The text of one message: a string as given, a structured message by its `message`.
     *
     * One element of the `$errors` map of {@see errorTexts()}, which is the
     * shape the framework hands over: a plain string, a `FieldMessage`, or the
     * structured message array. A nested list is unwrapped by the caller, so
     * the array type stays open here rather than repeating the shape.
     *
     * @param array<array-key, mixed>|FieldMessage|string $message
     */
    private static function messageText(array|FieldMessage|string $message): string
    {
        if ($message instanceof FieldMessage) {
            return $message->message;
        }

        if (!is_array($message)) {
            return $message;
        }

        $text = $message['message'] ?? '';

        return is_string($text) ? $text : '';
    }

    /**
     * Depth-first traversal of a schema array.
     *
     * Yields every FieldInterface and LayoutElementInterface node,
     * recursing into children of layout elements.
     *
     * @param array<int, FieldInterface|LayoutElementInterface> $schema
     *
     * @return iterable<FieldInterface|LayoutElementInterface>
     */
    private function walk(array $schema): iterable
    {
        foreach ($schema as $item) {
            yield $item;
            if ($item instanceof LayoutElementInterface) {
                yield from $this->walk($item->children());
            }
        }
    }
}
