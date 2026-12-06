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
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * An in-memory failure transport that can refuse to write.
 *
 * @internal
 */
final class FailableInMemoryTransport extends InMemoryTransport
{
    public bool $failSends = false;

    public function send(Envelope $envelope): Envelope
    {
        if ($this->failSends) {
            throw new class('the failure transport cannot write') extends RuntimeException {};
        }

        return parent::send($envelope);
    }
}
