<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Line;

use Middag\Framework\Tests\Cases\Line\LineAdapter as Strategy;
use Middag\Moodle\Tests\Cases\Queue\QueueAdapter;

/** The strategy of the waits is the one of the framework. The time that somebody asks for is of the queue of Moodle. */
final readonly class LineAdapter
{
    public function __construct(private QueueAdapter $queue, private Strategy $strategy) {}

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function wait_before(array $step): array
    {
        if (!isset($step['asked'])) {
            return $this->strategy->wait_before($step);
        }

        $id = "asked-{$step['asked']}";
        $this->queue->enqueue(['at' => 0, 'id' => $id, 'type' => 'plain']);
        $attempt = $this->queue->claim(['at' => 0, 'id' => $id])['attempt'];

        return ['seconds' => $this->queue->finish(['at' => 0, 'id' => $id, 'attempt' => $attempt, 'result' => 'later', 'code' => 'call', 'seconds' => $step['asked']])['available_at']];
    }
}
