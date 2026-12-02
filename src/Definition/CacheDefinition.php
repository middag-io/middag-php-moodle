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
use Middag\Moodle\Domain\Platform\Enum\CacheMode;

/**
 * Cache store definition for db/caches.php.
 *
 * @api
 */
final readonly class CacheDefinition implements DefinitionInterface
{
    public function __construct(
        public string $name,
        public CacheMode $mode = CacheMode::Application,
        public bool $simpleKeys = true,
        public bool $simpleData = false,
        public ?string $minMoodle = null,
        public ?string $maxMoodle = null,
    ) {}

    public function toMoodleArray(string $pluginName): array
    {
        $entry = [
            'mode' => $this->mode->toMoodleValue(),
            'simplekeys' => $this->simpleKeys,
        ];

        if ($this->simpleData) {
            $entry['simpledata'] = true;
        }

        return $entry;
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
