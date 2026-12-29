<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host\App\src;

use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Database\Contract\TransactionManagerInterface;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/** What any service of the plugin receives. */
final readonly class Ports
{
    public function __construct(
        public ConnectionAdapterInterface $connection,
        public TransactionManagerInterface $transactions,
        public MailerInterface $mailer,
        public MessageBusInterface $bus,
        public EventDispatcherInterface $events,
        public HookManagerInterface $hooks,
    ) {}
}
