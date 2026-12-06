<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Output;

use Middag\Moodle\Support\HtmlWriterSupport;

/**
 * Base class for internal UI Blocks/Widgets.
 *
 * NOTE: This is NOT a standard Moodle Block (block_base).
 * It is a reusable UI component/driver used by a block plugin or by plugin pages.
 *
 * This allows a 'local' plugin to drive content dynamically into a block
 * plugin without modifying the block plugin itself.
 *
 * Extension point. A subclass:
 *  - must implement setTitle() (assign $this->title) and processContent()
 *    (return the template data);
 *  - may override the TEMPLATE constant and declare its own constructor;
 *  - may read and write the protected $title and $attributes properties, and
 *    call the protected getAttributes();
 *  - may read the protected $content property: it holds the memoized
 *    processContent() result, which getContent() assigns on its first call,
 *    so a value written to it before then is discarded.
 *
 * Attributes set with setAttribute() reach the output: render() passes them,
 * formatted by getAttributes(), to the widget data as an `attributes` key,
 * unless processContent() already returned one.
 *
 * getTitle(), getContent(), setAttribute(), render() and getAttributes() are
 * final: the lazy title, the content memoization and the widget rendering
 * pipeline are owned by this class.
 *
 * @api
 */
abstract class AbstractBlock
{
    /**
     * The template associated with this block.
     *
     * This constant holds the name the template
     * used to render the output of the block. If empty, a
     * default template might be used.
     *
     * Override in child classes (part of the extension contract).
     */
    public const TEMPLATE = '';

    /** @var string The title of the block. */
    protected string $title = '';

    /** @var array<string, mixed> The memoized processContent() result; read-only for subclasses. */
    protected array $content = [];

    /** @var array<string, string> Additional HTML attributes for the block container. */
    protected array $attributes = [];

    /** @var bool Flag to check if content has been processed to allow caching (Memoization) */
    private bool $processed = false;

    /**
     * Logic to determine and set the block title.
     * Called automatically by getTitle() while the title is empty.
     * Subclasses must implement it and assign $this->title.
     */
    abstract public function setTitle(): void;

    /**
     * Get the block title, lazily loading it if empty.
     *
     * @return string the title of the block
     */
    final public function getTitle(): string
    {
        if ($this->title === '') {
            $this->setTitle();
        }

        return $this->title;
    }

    /**
     * Main logic to fetch data for the block.
     *
     * Subclasses must implement it. getContent() calls it at most once per
     * instance and memoizes the result; a 'title' key, when absent, is filled
     * from getTitle() at render time.
     *
     * @return array<string, mixed> data to be passed to the template
     */
    abstract public function processContent(): array;

    /**
     * Retrieves all the content of the block with memoization.
     *
     * Using a boolean flag ($processed) is safer than checking for empty array,
     * as the content might legitimately be empty after processing.
     *
     * @return array<string, mixed>
     */
    final public function getContent(): array
    {
        if (!$this->processed) {
            $this->content = $this->processContent();
            $this->processed = true;
        }

        return $this->content;
    }

    /**
     * Sets an HTML attribute for the block wrapper.
     *
     * @param string $key   the attribute name
     * @param string $value the attribute value
     */
    final public function setAttribute(string $key, string $value): void
    {
        $this->attributes[$key] = $value;
    }

    /**
     * Renders the widget using the specified template and processed content.
     *
     * @return string the rendered output of the widget
     */
    final public function render(): string
    {
        global $OUTPUT;

        // Ensure dependencies are loaded
        if (!class_exists(Widget::class)) {
            // @codeCoverageIgnoreStart — Widget is this library's own class and
            // is always autoloadable inside the suite; the guard only matters
            // for hosts with a broken installation.
            return ''; // Fail silently or log error if widget class is missing
            // @codeCoverageIgnoreEnd
        }

        // Prepare data using get_content() to leverage memoization
        $data = $this->getContent();

        $data['title'] ??= $this->getTitle();
        $data['attributes'] ??= $this->getAttributes();

        // We wrap the data in the widget class responsible for the '{component}/widget' structure
        $widget = new Widget(static::TEMPLATE, $this->component(), ['data' => $data]);

        // Export for template usually requires the renderer instance
        return $OUTPUT->render_from_template($this->component() . '/widget', $widget->export_for_template($OUTPUT));
    }

    /**
     * The frankenstyle component that owns the block's widget template.
     */
    abstract protected function component(): string;

    /**
     * Gets the attributes string safely using Moodle's html_writer.
     * This handles escaping and boolean attributes correctly.
     *
     * @return string the attributes formatted for HTML
     */
    final protected function getAttributes(): string
    {
        if ($this->attributes === []) {
            return '';
        }

        return HtmlWriterSupport::attributes($this->attributes);
    }
}
