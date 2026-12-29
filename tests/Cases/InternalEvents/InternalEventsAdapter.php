<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\InternalEvents;

use LogicException;
use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Runtime\NoAuthenticator;
use Middag\Framework\Tests\Cases\Applications;
use Middag\Framework\Tests\Cases\InternalEvents\App\src\Filters;
use Middag\Framework\Tests\Cases\InternalEvents\App\src\Happened;
use Middag\Framework\Tests\Cases\InternalEvents\App\src\Later;
use Middag\Framework\Tests\Cases\RunningApplication;
use Middag\Moodle\Tests\Cases\Host\App\src\Ports;
use Middag\Moodle\Tests\Cases\Host\Tables;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Throwable;

/**
 * One operation writes a row and publishes the fact, in one transaction, with
 * the dispatcher, the transactions and the hooks that a service of a plugin
 * receives.
 *
 * A listener that runs after the commit gives its work to `afterCommit()`, and
 * one in the queue sends a message: these are the two ways that the library has.
 */
final class InternalEventsAdapter extends AbstractLogger
{
    private readonly RunningApplication $application;

    private readonly Ports $services;

    /** @var list<string> */
    private array $ran = [];

    /** @var list<string> */
    private array $after = [];

    /** @var list<array{string, array<string, mixed>}> */
    private array $lines = [];

    /** @param array<string, mixed> $suite */
    public function __construct(private readonly array $suite, string $folder)
    {
        global $CFG;

        ini_set('error_log', "{$folder}/php.log");
        // Who develops is warned of a filter that returns nothing. In Moodle the site says who does, and it is read in
        // the start. That site also shows on the screen what the library has to say of the start.
        [$before, $CFG->debugdisplay] = [$CFG->debugdisplay, 1];
        ob_start();
        $this->application = Applications::start(
            projectDir: $folder,
            authenticator: NoAuthenticator::None,
            accessDefault: AccessDefault::Public,
            environment: 'test',
            trustedHosts: ['^localhost$'],
            logger: $this,
            transports: ['later' => new TransportOptions('doctrine://default?queue_name=later'), 'failed' => new TransportOptions('doctrine://default?queue_name=failed')],
            failureTransport: 'failed',
        );
        ob_end_clean();
        $CFG->debugdisplay = $before;
        $this->services = $this->application->container()->get(Ports::class);
        (new Tables())->create('saved', ['event'], false);
    }

    /** @param array<string, mixed> $context */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->lines[] = [(string) $message, $context];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function listen(array $step): array
    {
        $name = $step['name'];
        $fails = $step['fails'] ?? false;
        $work = function () use ($name, $fails): void {
            if ($fails) {
                throw new RuntimeException("{$name} failed");
            }
        };

        $this->services->events->addListener($step['event'], function (Happened $event) use ($step, $name, $fails, $work): void {
            if ($step['queue'] ?? false) {
                $this->services->bus->dispatch(new Later($name, $fails));

                return;
            }

            if ($step['after'] ?? false) {
                $this->services->transactions->afterCommit(function () use ($name, $work): void {
                    $work();
                    $this->after[] = $name;
                });

                return;
            }

            $work();
            $this->ran[] = $name;

            if (isset($step['publishes'])) {
                $this->services->events->dispatch($event, $step['publishes']);
            }
        });

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function publish(array $step): array
    {
        global $DB;

        $this->ran = [];
        $this->lines = [];
        @unlink((string) ini_get('error_log'));
        $before = count($this->after);

        try {
            $this->services->transactions->executeAtomic(function () use ($step, $DB): void {
                $DB->insert_record('local_cases_saved', (object) ['event' => $step['event']]);
                $this->services->events->dispatch(new Happened($step['facts']), $step['event']);
            });
            $end = ['saved' => true];
        } catch (Throwable $throwable) {
            $end = ['saved' => false, 'error' => $throwable->getMessage()];
        }

        $warned = $this->told('was not delivered: it was dispatched inside') !== [];

        // Each listener of a circle is one more event: the library stops it where the suite says.
        if ($warned && count($this->ran) !== $this->suite['world']['most_hops']) {
            throw new LogicException('The circle was stopped after ' . count($this->ran) . ' events.');
        }

        return $end + [
            'ran' => $this->ran,
            'after' => array_slice($this->after, $before),
            'lost' => $this->lost(),
            'warned' => $warned,
        ];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function look(array $step): array
    {
        global $DB;

        $waiting = array_map(static fn (string $data): string => json_decode($data, true, 512, JSON_THROW_ON_ERROR)['body'], array_values($DB->get_fieldset_select('task_adhoc', 'customdata', "component = 'local_cases'")));

        return [
            'saved' => $DB->count_records('local_cases_saved'),
            'waiting' => array_map(static fn (string $body): string => json_decode($body, true, 512, JSON_THROW_ON_ERROR)['listener'], $waiting),
            'after' => $this->after,
        ];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function filter_with(array $step): array
    {
        $filter = array_key_exists('returns', $step)
            ? [Filters::class, $step['name']]
            : static fn (int $value): int => $value * ($step['times'] ?? 1) - ($step['minus'] ?? 0);
        isset($step['priority']) ? $this->services->hooks->addFilter($step['hook'], $filter, $step['priority']) : $this->services->hooks->addFilter($step['hook'], $filter);

        return [];
    }

    /**
     * The library names the filter that returned nothing by its class and its method.
     *
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function ask(array $step): array
    {
        $value = $this->services->hooks->applyFilters($step['hook'], $step['value']);

        return ['value' => $value, 'told' => array_map(static fn (array $context): string => str_replace(Filters::class . '::', '', $context['callback']), $this->told('returned nothing, and the value is lost'))];
    }

    /** @return list<array<string, mixed>> the context of each line with that text */
    public function told(string $text): array
    {
        return array_column(array_filter($this->lines, static fn (array $line): bool => str_contains($line[0], $text)), 1);
    }

    /** @return list<string> the work after the commit that failed, as the log tells it */
    private function lost(): array
    {
        // In Moodle that line goes to the log of the server, and not to the one that the application gives.
        preg_match_all('/A work that ran after the commit failed.*RuntimeException: (\w+) failed in /', (string) @file_get_contents((string) ini_get('error_log')), $match);

        return $match[1];
    }
}
