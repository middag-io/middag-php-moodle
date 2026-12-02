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
use Middag\Moodle\Domain\Platform\Enum\CheckType;

/**
 * Check definition for Moodle's Check API.
 *
 * Extensions declare checks via typed metadata. Checks are collected at
 * runtime for lib.php callbacks and are not generated into db/ files.
 *
 * @api
 */
final readonly class CheckDefinition implements DefinitionInterface
{
    /**
     * @param string      $name      check identifier (e.g. 'eav_integrity')
     * @param string      $classname FQCN of the check class extending \core\check\check
     * @param CheckType   $type      check category
     * @param null|string $minMoodle minimum Moodle version (null = no minimum)
     * @param null|string $maxMoodle maximum Moodle version (null = no maximum)
     */
    public function __construct(
        public string $name,
        public string $classname,
        public CheckType $type = CheckType::Status,
        public ?string $minMoodle = null,
        public ?string $maxMoodle = null,
    ) {}

    public function toMoodleArray(string $pluginName): array
    {
        return [
            'classname' => $this->classname,
            'type' => $this->type->toMoodleValue(),
        ];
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
