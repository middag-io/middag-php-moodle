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
use Middag\Moodle\Domain\Event\Enum\EventEdulevel;

/**
 * Typed event definition for Moodle event classes.
 *
 * Extensions declare outbound Moodle events via `get_event_definitions()`.
 * The `build_statics:events` pipeline generates the corresponding event
 * classes in `classes/event/` from these definitions.
 *
 * @api
 */
final readonly class EventDefinition implements DefinitionInterface
{
    /**
     * @param string        $name        event name without extension prefix (e.g. 'order_created')
     * @param string        $crud        CRUD operation: 'c', 'r', 'u', 'd'
     * @param EventEdulevel $edulevel    educational level
     * @param string        $objecttable Moodle DB table associated with the event
     *                                   (empty when the event is not tied to a table);
     *                                   the consumer supplies its own table — the adapter
     *                                   holds no product schema default
     * @param string        $description human-readable description for Moodle log
     * @param null|string   $minMoodle   minimum Moodle version (null = no minimum)
     * @param null|string   $maxMoodle   maximum Moodle version (null = no maximum)
     */
    public function __construct(
        public string $name,
        public string $crud = 'c',
        public EventEdulevel $edulevel = EventEdulevel::Other,
        public string $objecttable = '',
        public string $description = '',
        public ?string $minMoodle = null,
        public ?string $maxMoodle = null,
    ) {}

    /**
     * Render as Moodle-compatible array for db/events.php observer registration.
     */
    public function toMoodleArray(string $pluginName): array
    {
        return [
            'crud' => $this->crud,
            'edulevel' => $this->edulevel->toMoodleValue(),
            'objecttable' => $this->objecttable,
        ];
    }

    /**
     * Get the fully qualified event class name.
     *
     * The frankenstyle plugin name is a single namespace segment in Moodle
     * (`\local_example\event\...`), never split on underscores.
     *
     * @param string      $pluginName frankenstyle plugin name (e.g. 'local_example')
     * @param null|string $extension  extension slug
     */
    public function getEventClassname(string $pluginName, ?string $extension = null): string
    {
        $prefix = $extension !== null && $extension !== 'core' ? $extension . '_' : '';

        return '\\' . $pluginName . '\event\\' . $prefix . $this->name;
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
