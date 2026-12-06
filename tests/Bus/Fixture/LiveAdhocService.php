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

use core\task\adhoc_task;
use Middag\Moodle\Domain\Task\Contract\AdhocServiceInterface;

/**
 * The adhoc service the queue transport uses, over {@see LiveAdhocQueue}.
 *
 * @internal
 */
final class LiveAdhocService implements AdhocServiceInterface
{
    public int $queued = 0;

    public bool $accept = true;

    public function create(string $classname, array $data = [], ?int $userid = null): adhoc_task
    {
        $task = new $classname();
        $task->set_component('local_producta');
        $task->set_custom_data($data);
        $task->set_userid($userid);

        return $task;
    }

    public function queue(adhoc_task $task, bool $avoidDuplicates = false): bool
    {
        ++$this->queued;

        if (!$this->accept) {
            return false;
        }

        return LiveAdhocQueue::queue($task) !== false;
    }

    public function rescheduleOrQueue(adhoc_task $task): void {}

    public function list(string $classname, bool $failedOnly = false): array
    {
        return [];
    }
}
