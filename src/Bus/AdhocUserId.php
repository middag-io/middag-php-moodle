<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Bus;

use core\task\adhoc_task;
use Middag\Framework\Bus\Context\UserContextStamp;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;

/**
 * The one rule that turns the id of a {@see UserContextStamp} into a Moodle user id.
 *
 * The stamp carries `int|string|null`. A positive integer and a decimal string
 * such as "42" are accepted, and `null` or no stamp means no user. Anything
 * else is refused: the id is never cast, so "abc" does not become 0 and a
 * string with a sign or a space does not become a user.
 *
 * @internal
 */
final class AdhocUserId
{
    /**
     * @throws InvalidArgumentException when the id is not an accepted Moodle user id
     */
    public static function parse(int|string|null $id): ?int
    {
        if ($id === null) {
            return null;
        }

        if (is_int($id) && $id > 0) {
            return $id;
        }

        if (is_string($id) && preg_match('/^[1-9][0-9]*$/', $id) === 1 && (string) (int) $id === $id) {
            return (int) $id;
        }

        throw new InvalidArgumentException(sprintf(
            'The user context id must be null, a positive integer or a decimal string; got %s.',
            get_debug_type($id),
        ));
    }

    /**
     * The Moodle user the envelope names, or null when it names none.
     *
     * @throws InvalidArgumentException when the stamp carries an id that is not accepted
     */
    public static function ofEnvelope(Envelope $envelope): ?int
    {
        $stamp = $envelope->last(UserContextStamp::class);

        return $stamp instanceof UserContextStamp ? self::parse($stamp->getUserId()) : null;
    }

    /**
     * The type of the id a stamp carries, for a log line that must not carry the id.
     */
    public static function stampType(Envelope $envelope): string
    {
        $stamp = $envelope->last(UserContextStamp::class);

        return $stamp instanceof UserContextStamp ? get_debug_type($stamp->getUserId()) : 'none';
    }

    /**
     * Whether the stamped user agrees with the user of the task. The adapter
     * queues tasks without a user, so a task without one agrees with any
     * stamp; a task queued with a user (an earlier release) agrees only with
     * that user, and a message with no stamped user agrees with any task.
     */
    public static function agrees(?int $stamped, adhoc_task $task): bool
    {
        return self::agreesWithOwner($stamped, $task->get_userid());
    }

    /**
     * {@see self::agrees()}, for the user that a row of `task_adhoc` holds.
     */
    public static function agreesWithOwner(?int $stamped, mixed $owner): bool
    {
        if ($stamped === null) {
            return true;
        }

        return $owner === null || (int) $owner === 0 || (int) $owner === $stamped;
    }
}
