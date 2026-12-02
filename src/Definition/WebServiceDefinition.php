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
 * Web service group definition for the $services array in db/services.php.
 *
 * Each web service groups a set of external functions into a named service
 * that can be enabled/disabled and optionally restricted to specific users.
 *
 * @api
 */
final readonly class WebServiceDefinition implements DefinitionInterface
{
    /**
     * @param string   $name            human-readable service name
     * @param string   $shortname       machine name used as the $services array key
     * @param string[] $functions       external function names included in this service
     * @param bool     $enabled         whether the service is enabled by default
     * @param int      $restrictedUsers whether the service is restricted to specific users (0 = no, 1 = yes)
     * @param ?string  $minMoodle       minimum Moodle version (inclusive), or null for no constraint
     * @param ?string  $maxMoodle       maximum Moodle version (inclusive), or null for no constraint
     */
    public function __construct(
        public string $name,
        public string $shortname,
        public array $functions,
        public bool $enabled = true,
        public int $restrictedUsers = 0,
        public ?string $minMoodle = null,
        public ?string $maxMoodle = null,
    ) {}

    public function toMoodleArray(string $pluginName): array
    {
        return [
            'shortname' => $this->shortname,
            'enabled' => (int) $this->enabled,
            'restrictedusers' => $this->restrictedUsers,
            'functions' => $this->functions,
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
        return $this->shortname;
    }
}
