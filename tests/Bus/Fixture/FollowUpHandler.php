<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use Middag\Moodle\Exception\LoginAsDispatchException;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * Sends one more message, and keeps the refusal.
 *
 * @internal
 */
final class FollowUpHandler
{
    /** @var list<StampInterface> */
    public static array $stamps = [];

    public static int $calls = 0;

    public static ?LoginAsDispatchException $refusal = null;

    public function __invoke(HeldCommand $command): void
    {
        ++self::$calls;
        $bus = PluginAKernel::get('messenger.bus.default');
        \assert($bus instanceof MessageBusInterface);

        try {
            $bus->dispatch(new Envelope(new QueuedCommand('follow'), self::$stamps));
        } catch (LoginAsDispatchException $exception) {
            self::$refusal = $exception;
        }
    }
}
