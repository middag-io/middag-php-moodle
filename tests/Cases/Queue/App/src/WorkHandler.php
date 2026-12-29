<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Queue\App\src;

use Middag\Framework\Tests\Cases\Queue\App\src\Plain;
use Middag\Framework\Tests\Cases\Queue\App\src\Receipt;
use Middag\Framework\Tests\Cases\Queue\App\src\Work;
use Middag\Moodle\Tests\Cases\Host\HeldWork;
use RuntimeException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/** Stops in the middle of the work, and ends as the case says. The process that dies never comes back. */
final class WorkHandler
{
    #[AsMessageHandler]
    public function plain(Plain $work): void
    {
        $this->work($work);
    }

    #[AsMessageHandler]
    public function receipt(Receipt $work): void
    {
        $this->work($work);
    }

    private function work(Work $work): void
    {
        $end = HeldWork::run(['id' => $work->id]);

        match ($end['result']) {
            'done' => null,
            'fail' => throw new RuntimeException($end['code'] ?? 'unexpected_error'),
            'refuse', 'hold' => throw new UnrecoverableMessageHandlingException($end['code']),
            'later' => throw new RecoverableMessageHandlingException($end['code'], retryDelay: $end['seconds'] * 1000),
        };
    }
}
