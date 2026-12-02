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

/**
 * Hook callback definition for db/hooks.php.
 *
 * Hooks were introduced in Moodle 4.3, so min_moodle defaults to '4.3'.
 *
 * @api
 */
final readonly class HookDefinition implements DefinitionInterface
{
    public function __construct(
        public string $hookClass,
        public array|string $callback,
        public int $priority = 0,
        public ?string $minMoodle = '4.3',
        public ?string $maxMoodle = null,
    ) {}

    public function toMoodleArray(string $pluginName): array
    {
        $entry = [
            'hook' => $this->hookClass,
            'callback' => $this->callback,
        ];

        if ($this->priority !== 0) {
            $entry['priority'] = $this->priority;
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
        return $this->hookClass;
    }
}
