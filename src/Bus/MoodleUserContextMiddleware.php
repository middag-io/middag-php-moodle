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

use core\cron;
use core\session\manager;
use core_user;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Throwable;

/**
 * Runs a received message as the Moodle user of its `UserContextStamp`, or as
 * no user when it has none (MDL-027, items 5 and 17).
 *
 * It serves every Worker of the adapter: the adhoc task under cron, a plugin
 * tick over {@see MoodleAdhocTransport::get()} and {@see FailedMessagesCli}.
 * The adhoc task carries no user (item 5), so cron runs it as the cron user,
 * the administrator; this middleware then switches to the stamped user, or,
 * for a message without a stamp or with a null one, to the empty user (id 0),
 * which holds only the capabilities of the role for users who are not logged
 * in. System privilege is never implicit. It acts only on an envelope that
 * carries a `ReceivedStamp`, so a message sent on the bus never switches user.
 *
 * A refused stamp, or a user that is missing, deleted, suspended or `nologin`
 * (the checks cron makes), throws
 * `UnrecoverableMessageHandlingException` from inside the handling, so the
 * Worker catches it and the failure listener keeps the message in the failure
 * transport. The previous user is restored in a `finally`, the empty user
 * (id 0) included: it is put back as is, never through `cron::setup_user(null)`,
 * which would log in the admin.
 *
 * @internal
 */
final class MoodleUserContextMiddleware implements MiddlewareInterface
{
    public const string ID = 'moodle_user_context';

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        global $USER;

        if (!$envelope->last(ReceivedStamp::class) instanceof ReceivedStamp) {
            return $stack->next()->handle($envelope, $stack);
        }

        try {
            $stamped = AdhocUserId::ofEnvelope($envelope);
        } catch (Throwable $throwable) {
            throw new UnrecoverableMessageHandlingException(sprintf('The user context id is not accepted (%s).', AdhocUserId::stampType($envelope)), 0, $throwable);
        }

        $current = isset($USER->id) ? (int) $USER->id : 0;

        if ($stamped === null) {
            return $current === 0 ? $this->asCurrentUser($envelope, $stack, $current) : $this->asNoUser($envelope, $stack);
        }

        if ($stamped === $current) {
            return $this->asCurrentUser($envelope, $stack, $current);
        }

        $previous = $USER;

        try {
            $user = core_user::get_user($stamped);

            if (!is_object($user)) {
                throw new UnrecoverableMessageHandlingException('The user of the message does not exist.');
            }

            core_user::require_active_user($user, true, true);
        } catch (UnrecoverableMessageHandlingException $exception) {
            throw $exception;
        } catch (Throwable $throwable) {
            throw new UnrecoverableMessageHandlingException('The user of the message is not active.', 0, $throwable);
        }

        cron::setup_user($user);

        try {
            return $stack->next()->handle($envelope, $stack);
        } finally {
            if ($current > 0) {
                cron::setup_user($previous);
            } else {
                // cron::setup_user(null) would log in the cron user (the admin), not the empty user.
                manager::set_user($previous);
            }
        }
    }

    /**
     * Handle the message as the user already set up, and put that user back
     * when the handler changed the global user, so the change does not leak
     * into the rest of the process (a CLI tick, the next task).
     */
    private function asCurrentUser(Envelope $envelope, StackInterface $stack, int $current): Envelope
    {
        global $USER;

        $previous = $USER;

        try {
            return $stack->next()->handle($envelope, $stack);
        } finally {
            if ($USER !== $previous) {
                if ($current > 0) {
                    cron::setup_user($previous);
                } else {
                    // cron::setup_user(null) would log in the cron user (the admin), not the empty user.
                    manager::set_user($previous);
                }
            }
        }
    }

    /**
     * Handle the message as the empty user, then put the previous user back as
     * is, through the session manager, which works in a web request too.
     */
    private function asNoUser(Envelope $envelope, StackInterface $stack): Envelope
    {
        global $CFG, $USER;

        $previous = $USER;
        $empty = new stdClass();
        $empty->id = 0;
        $empty->mnethostid = $CFG->mnet_localhost_id ?? 1;

        manager::set_user($empty);

        try {
            return $stack->next()->handle($envelope, $stack);
        } finally {
            manager::set_user($previous);
        }
    }
}
