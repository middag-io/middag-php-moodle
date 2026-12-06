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

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;

/**
 * A receiver that yields one envelope once.
 *
 * `ack()` and `reject()` only mark the envelope as finished: Moodle deletes the
 * adhoc row itself when the task's `execute()` returns.
 *
 * @internal
 */
final class OneEnvelopeReceiver implements ReceiverInterface
{
    private bool $yielded = false;

    private bool $finished = false;

    public function __construct(private readonly Envelope $envelope) {}

    /**
     * @return iterable<Envelope>
     */
    public function get(): iterable
    {
        if ($this->yielded) {
            return [];
        }

        $this->yielded = true;

        return [$this->envelope];
    }

    public function ack(Envelope $envelope): void
    {
        $this->finished = true;
    }

    public function reject(Envelope $envelope): void
    {
        $this->finished = true;
    }

    public function isFinished(): bool
    {
        return $this->finished;
    }
}
