<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Domain\Platform;

use Middag\Framework\Exception\MiddagValidationException;
use Stringable;

/**
 * Validated Moodle component name in Frankenstyle format (e.g. 'mod_assign', 'local_example').
 *
 * @api
 */
final readonly class Frankenstyle implements Stringable
{
    public function __construct(
        /** Plugin type (e.g. 'mod', 'local', 'block', 'auth', 'tool'). */
        public string $type,
        /** Plugin name (lowercase alphanumeric). */
        public string $name,
    ) {}

    public function __toString(): string
    {
        return $this->type . '_' . $this->name;
    }

    /**
     * Parse from component string (e.g. 'mod_assign').
     *
     * @throws MiddagValidationException if format is invalid
     */
    public static function fromString(string $component): self
    {
        $component = trim($component);

        if ($component === '' || !str_contains($component, '_')) {
            throw new MiddagValidationException(
                sprintf("Invalid Frankenstyle component: '%s'. Expected 'type_name' format.", $component),
            );
        }

        $pos = strpos($component, '_');
        $type = substr($component, 0, $pos);
        $name = substr($component, $pos + 1);

        // Moodle allows `_` inside a name, never doubled or last, except for an
        // activity module: block_course_list is a plugin.
        $pattern = $type === 'mod' ? '/^[a-z][a-z0-9]*$/' : '/^[a-z](?:[a-z0-9]|_(?=[a-z0-9]))*$/';

        if (!preg_match($pattern, $name)) {
            throw new MiddagValidationException(
                sprintf("Invalid Frankenstyle name: '%s'. Must match %s.", $name, $pattern),
            );
        }

        if (!preg_match('/^[a-z]+$/', $type)) {
            throw new MiddagValidationException(
                sprintf("Invalid Frankenstyle type: '%s'. Must be lowercase letters only.", $type),
            );
        }

        return new self($type, $name);
    }

    public static function local(string $name): self
    {
        return self::fromString('local_' . $name);
    }

    public static function mod(string $name): self
    {
        return self::fromString('mod_' . $name);
    }

    public static function block(string $name): self
    {
        return self::fromString('block_' . $name);
    }

    public static function auth(string $name): self
    {
        return self::fromString('auth_' . $name);
    }

    public static function tool(string $name): self
    {
        return self::fromString('tool_' . $name);
    }

    public function equals(self $other): bool
    {
        return $this->type === $other->type && $this->name === $other->name;
    }
}
