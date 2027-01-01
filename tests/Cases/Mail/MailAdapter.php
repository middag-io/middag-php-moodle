<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Mail;

use Middag\Framework\Mail\RefusedRecipientsException;
use Middag\Framework\Tests\Cases\Mail\MailAdapter as InTheFramework;

/**
 * The mail of the framework, over the one of Moodle. The error of a message that
 * Moodle did not send says how many were refused and of how many nobody knows:
 * see {@see RefusedRecipientsException}. The other adapter reads only the first.
 */
final readonly class MailAdapter
{
    private InTheFramework $mail;

    /** @param array<string, mixed> $suite */
    public function __construct(array $suite, string $folder)
    {
        $this->mail = new InTheFramework($suite, $folder);
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function send(array $step): array
    {
        $end = $this->mail->send($step);

        return preg_match('/: 0 refused, \d+ delivered, [1-9]\d* unknown\./', $end['text'] ?? '') === 1 ? ['outcome' => 'unknown'] + $end : $end;
    }
}
