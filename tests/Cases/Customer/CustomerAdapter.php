<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Customer;

use LogicException;
use Middag\Framework\Tests\Cases\Applications;
use Middag\Framework\Tests\Cases\Customer\App\src\CustomerScope;
use Middag\Framework\Tests\Cases\RunningApplication;
use Middag\Moodle\Tests\Cases\Customer\App\src\Contract;
use Middag\Moodle\Tests\Cases\Customer\App\src\Payment;
use Middag\Moodle\Tests\Cases\Host\App\src\Ports;
use Middag\Moodle\Tests\Cases\Host\Tables;

/**
 * Reads and writes with the models of a plugin, over the database of the site. Each
 * class has the filter of the customer on it, with `#[ScopedBy]`.
 */
final class CustomerAdapter
{
    /** The application stays alive as long as its connection is used. */
    private readonly RunningApplication $application;

    /** @var array<string, int> the number that the database gave to each row of the case */
    private array $ids = [];

    /** @param array<string, mixed> $suite */
    public function __construct(array $suite, string $folder)
    {
        $this->application = Applications::start(projectDir: $folder, environment: 'test');
        $connection = $this->application->container()->get(Ports::class)->connection;
        $tables = new Tables();
        $tables->create('contract', ['customer', 'title']);
        $tables->create('payment', ['customer', ['name' => 'contract', 'type' => 'int', 'length' => 10, 'notnull' => true]]);

        foreach ($suite['data']['contract'] as [$customer, $id, $title]) {
            $this->ids[$id] = $connection->insert('contract', ['ref' => $id, 'customer' => $customer, 'title' => $title]);
        }

        foreach ($suite['data']['payment'] as [$customer, $id, $contract]) {
            $connection->insert('payment', ['ref' => $id, 'customer' => $customer, 'contract' => $this->ids[$contract]]);
        }

        // A payment of another customer that names a contract of `a`: the key of the relation alone would bring it.
        $connection->insert('payment', ['ref' => 'pb2', 'customer' => 'b', 'contract' => $this->ids['a1']]);
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function request(array $step): array
    {
        CustomerScope::$customer = $step['customer'];

        return match ($step['do']) {
            'list' => ['ids' => Contract::query()->orderBy('id')->pluck('ref')],
            'count' => ['count' => Contract::query()->count()],
            'related' => $this->found($this->ids[$step['id']], static fn (Contract $contract): array => ['ids' => $contract->payments()->getResults()->map(static fn (Payment $payment): string => $payment->ref)->all()]),
            'search' => ['ids' => $this->search($step['any'])],
            default => throw new LogicException("No operation for {$step['do']}."),
        };
    }

    /** @param callable(Contract): array<string, mixed> $answer @return array<string, mixed> */
    private function found(int $id, callable $answer): array
    {
        $contract = Contract::find($id);

        return $contract instanceof Contract ? $answer($contract) : ['error' => 'not_found'];
    }

    /**
     * Each text goes last once, because what is beside the filter is what the
     * filter would hold if the alternatives were not one condition.
     *
     * @param list<string> $titles
     *
     * @return list<string>
     */
    private function search(array $titles): array
    {
        $found = [];

        foreach ($titles as $last) {
            $query = Contract::query();

            foreach ([...array_diff($titles, [$last]), $last] as $title) {
                $query->orWhere('title', $title);
            }

            array_push($found, ...$query->pluck('ref'));
        }

        $found = array_values(array_unique($found));
        sort($found);

        return $found;
    }
}
