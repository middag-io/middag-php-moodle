<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Definition;

use Middag\Moodle\Definition\Contract\DefinitionInterface;
use Middag\Moodle\Domain\Context\Enum\ContextLevel;

/**
 * Typed file area definition.
 *
 * Extensions declare file areas via `get_file_area_definitions()`.
 * The pluginfile delegation reads from these definitions to route
 * file serving to the correct handler.
 *
 * @api
 */
final readonly class FileAreaDefinition implements DefinitionInterface
{
    /**
     * @param string       $name            area name without extension prefix (e.g. 'attachments')
     * @param ContextLevel $contextLevel    context level for this area
     * @param null|string  $handler         FQCN of a file_area_handler_interface implementation (null = default handler)
     * @param bool         $supportsPreview whether this area supports file preview/thumbnails
     * @param string       $description     human-readable description
     * @param null|string  $minMoodle       minimum Moodle version (null = no minimum)
     * @param null|string  $maxMoodle       maximum Moodle version (null = no maximum)
     */
    public function __construct(
        public string $name,
        public ContextLevel $contextLevel = ContextLevel::System,
        public ?string $handler = null,
        public bool $supportsPreview = false,
        public string $description = '',
        public ?string $minMoodle = null,
        public ?string $maxMoodle = null,
    ) {}

    public function toMoodleArray(string $pluginName): array
    {
        return [
            'contextlevel' => $this->contextLevel->toMoodleValue(),
            'supports_preview' => $this->supportsPreview,
        ];
    }

    /**
     * Get the fully qualified area name.
     *
     * @param null|string $extension extension slug
     */
    public function getQualifiedName(?string $extension = null): string
    {
        if ($extension === null || $extension === 'core') {
            return $this->name;
        }

        return $extension . '_' . $this->name;
    }

    public function isCompatible(string $moodleVersion): bool
    {
        if ($this->minMoodle !== null && version_compare($moodleVersion, $this->minMoodle, '<')) {
            return false;
        }

        if ($this->maxMoodle !== null && version_compare($moodleVersion, $this->maxMoodle, '>')) {
            return false;
        }

        return true;
    }

    public function getName(): string
    {
        return $this->name;
    }
}
