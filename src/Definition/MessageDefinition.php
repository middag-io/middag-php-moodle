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
use Middag\Moodle\Domain\Message\Enum\MessagePermission;

/**
 * Message provider definition for db/messages.php.
 *
 * @api
 */
final readonly class MessageDefinition implements DefinitionInterface
{
    public function __construct(
        public string $name,
        public MessagePermission $popup = MessagePermission::Permitted,
        public MessagePermission $email = MessagePermission::Permitted,
        public ?string $minMoodle = null,
        public ?string $maxMoodle = null,
    ) {}

    public function toMoodleArray(string $pluginName): array
    {
        return [
            'defaults' => [
                'popup' => $this->popup->toMoodleValue(),
                'email' => $this->email->toMoodleValue(),
            ],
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
