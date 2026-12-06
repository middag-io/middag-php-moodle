<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use RuntimeException;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * Handles {@see QueuedCommand}: it records the value, then fails as the mode says.
 *
 * @internal
 */
final class QueuedCommandHandler
{
    /** @var list<string> */
    public static array $handled = [];

    /** The Moodle user id of `$USER` at the moment of each handling. */
    public static array $users = [];

    public function __invoke(QueuedCommand $command): void
    {
        global $USER;

        self::$handled[] = $command->value;
        self::$users[] = (int) ($USER->id ?? 0);

        match ($command->mode) {
            QueuedCommand::FAIL => throw new RuntimeException('handler failed'),
            QueuedCommand::RECOVERABLE => throw new RecoverableMessageHandlingException('try again'),
            QueuedCommand::UNRECOVERABLE => throw new UnrecoverableMessageHandlingException('never'),
            default => null,
        };
    }

    public static function reset(): void
    {
        self::$handled = [];
        self::$users = [];
    }
}
