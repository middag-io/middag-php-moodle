<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Schedule\App\src;

use Middag\Framework\Bus\Contract\UserContextResolverInterface;
use Middag\Moodle\Tests\Cases\Host\HeldWork;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** The work of every schedule: it says that it began, and goes on until the case ends it. */
final class Runs
{
    public function __construct(private readonly UserContextResolverInterface $user) {}

    #[AsMessageHandler]
    public function nightly(Nightly $command): void
    {
        $this->run('nightly');
    }

    #[AsMessageHandler]
    public function quarter(Quarter $command): void
    {
        $this->run('quarter');
    }

    #[AsMessageHandler]
    public function local(Local $command): void
    {
        $this->run('local');
    }

    #[AsMessageHandler]
    public function localEarly(LocalEarly $command): void
    {
        $this->run('local_early');
    }

    private function run(string $schedule): void
    {
        HeldWork::run(['schedule' => $schedule, 'person' => $this->user->getCurrentUserId(), 'user' => (int) ($GLOBALS['USER']->id ?? 0)]);
    }
}
