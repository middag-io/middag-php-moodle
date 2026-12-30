<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

if (!function_exists('s')) {
    function s($var): string
    {
        return htmlspecialchars((string) $var, ENT_QUOTES | ENT_HTML401 | ENT_SUBSTITUTE);
    }
}

if (!class_exists('MoodleQuickForm', false)) {
    /**
     * Recording stand-in for Moodle's MoodleQuickForm ($this->_form). Captures the
     * element/type/default/rule/error calls MformRenderer::definition() makes.
     */
    class MoodleQuickForm
    {
        /** @var array<int, array> */
        public array $elements = [];

        /** @var array<string, mixed> */
        public array $types = [];

        /** @var array<string, mixed> */
        public array $defaults = [];

        /** @var array<int, array> */
        public array $rules = [];

        /** @var array<string, mixed> */
        public array $elementErrors = [];

        /** @var array<string, list<string>> what was changed in the boxes of a date, by field */
        public array $years = [];

        public function addElement(mixed ...$args): mixed
        {
            $this->elements[] = $args;

            return $args;
        }

        /** The boxes of a date: the day, the year and the button of the calendar. */
        public function getElement(string $name): object
        {
            $box = fn (string $part): object => new class($this, $name, $part) {
                public function __construct(private MoodleQuickForm $form, private string $field, private string $part) {}

                public function getName(): string
                {
                    return $this->part;
                }

                public function addOption(string $text, string $value): void
                {
                    $this->form->years[$this->field][] = $this->part . ' ' . $text . ' ' . $value;
                }

                public function updateAttributes(array $attributes): void
                {
                    $this->form->years[$this->field][] = $this->part . ' ' . implode(' ', array_keys($attributes));
                }
            };

            return new class([$box('day'), $box('year'), $box('calendar')]) {
                public function __construct(private array $boxes) {}

                public function getElements(): array
                {
                    return $this->boxes;
                }
            };
        }

        public function setType(string $name, mixed $type): void
        {
            $this->types[$name] = $type;
        }

        public function setDefault(string $name, mixed $default): void
        {
            $this->defaults[$name] = $default;
        }

        public function addRule(string $name, mixed $message, mixed $type): void
        {
            $this->rules[] = [$name, $type];
        }

        public function setElementError(string $name, mixed $message): void
        {
            $this->elementErrors[$name] = $message;
        }
    }
}

if (!class_exists('moodleform', false)) {
    /**
     * Stand-in for Moodle's moodleform. The real base calls definition() from its
     * constructor after wiring $this->_form; this stub mirrors that so the
     * anonymous subclass MformRenderer builds runs its definition() immediately.
     */
    abstract class moodleform
    {
        public MoodleQuickForm $_form;

        /** The form that was shown last. */
        public static ?MoodleQuickForm $shown = null;

        public mixed $_submitted_data = null;

        public function __construct(
            mixed $action = null,
            public mixed $_customdata = null,
            string $method = 'post',
            string $target = '',
            mixed $attributes = null,
            bool $editable = true,
            mixed $ajaxformdata = null,
        ) {
            $this->_form = new MoodleQuickForm();
            $this->definition();
        }

        abstract public function definition();

        public function set_data(mixed $data): void
        {
            $this->_submitted_data = $data;
        }

        /** Echoes a marker plus one span per element error, so tests can read what setElementError() received. */
        public function display(): void
        {
            self::$shown = $this->_form;
            echo '<form class="mform">rendered';
            foreach ($this->_form->elementErrors as $name => $message) {
                echo '<span class="error" data-field="' . $name . '">' . $message . '</span>';
            }
            echo '</form>';
        }
    }
}
