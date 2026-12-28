<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Definition;

use Middag\Moodle\Definition\Contract\DefinitionInterface;
use Middag\Moodle\Domain\Context\Enum\ContextLevel;
use Middag\Moodle\Security\Enum\CapabilityRisk;
use Middag\Moodle\Security\Enum\CapabilityType;

/**
 * Capability definition for db/access.php.
 *
 * A new permission enters only the roles that `$archetypes` names. `$cloneFrom`
 * says which permission this one came from, and is not written to the file:
 * Moodle's `clonepermissionsfrom` would give the new permission to every role
 * that has the other one, the roles that the school made included, and would
 * ignore the archetypes.
 *
 * @api
 */
final readonly class CapabilityDefinition implements DefinitionInterface
{
    /**
     * Value of Moodle's CAP_ALLOW (lib/accesslib.php). Kept as a literal so
     * the definition renders in a db/access.php file, and in a test, without
     * the Moodle runtime (MDL-016 item 6).
     */
    private const int CAP_ALLOW = 1;

    public function __construct(
        public string $name,
        public array $archetypes = [],
        public CapabilityType $type = CapabilityType::Read,
        public ContextLevel $context = ContextLevel::System,
        public CapabilityRisk $risk = CapabilityRisk::Spam,
        public ?string $cloneFrom = null,
        public ?string $minMoodle = null,
        public ?string $maxMoodle = null,
    ) {}

    public function toMoodleArray(string $pluginName): array
    {
        $entry = [
            'riskbitmask' => $this->risk->toMoodleValue(),
            'captype' => $this->type->toMoodleValue(),
            'contextlevel' => $this->context->toMoodleValue(),
            'archetypes' => [],
        ];

        foreach ($this->archetypes as $role) {
            $entry['archetypes'][$role] = self::CAP_ALLOW;
        }

        return $entry;
    }

    /**
     * Get the fully qualified capability name (with plugin prefix).
     *
     * @param string $pluginName Frankenstyle plugin name (e.g. 'local_example').
     * @param string $extension  Extension slug. 'core' or null = no prefix.
     */
    public function getQualifiedName(string $pluginName, ?string $extension = null): string
    {
        $prefix = str_replace('_', '/', $pluginName);

        if ($extension === null || $extension === 'core') {
            return $prefix . ':' . $this->name;
        }

        return $prefix . ':' . $extension . '_' . $this->name;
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
