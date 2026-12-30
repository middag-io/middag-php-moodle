<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Cache;

use ArgumentCountError;
use cache;
use Closure;
use Error;
use Fiber;
use InvalidArgumentException;
use LogicException;
use Middag\Framework\Cache\CacheArea;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Runtime\NoAuthenticator;
use Middag\Framework\Tests\Cases\Applications;
use Middag\Framework\Tests\Cases\Cache\App\src\CaseClock;
use Middag\Framework\Tests\Cases\Cache\App\src\Services;
use Middag\Framework\Tests\Cases\Cache\App\src\Store;
use Middag\Framework\Tests\Cases\Cache\SourceDown;
use Middag\Framework\Tests\Cases\RunningApplication;
use Middag\Moodle\Tests\Cases\Host\Tables;
use moodle_database;
use ReflectionClass;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Reads and writes as a service of the plugin does: the source is a table of the
 * site, and the pool is an area of the cache of Moodle, over the server of the
 * case. A transaction that stays open is another application, with its own
 * connection, over the same cache server.
 */
final class CacheAdapter
{
    private const string OUTSIDE = '';

    /** @var array<string, Services> */
    private array $services = [];

    /** @var array<string, RunningApplication> alive as long as its services are used */
    private array $applications = [];

    /** @var array<string, Fiber<mixed, mixed, mixed, mixed>> the transactions that are open */
    private array $open = [];

    /** @var array<string, array{Fiber<mixed, mixed, mixed, mixed>}> the readings that did not end */
    private array $slow = [];

    private int $format = 1;

    private bool $sourceIsUp = true;

    private int $sourceReads = 0;

    /** @var array<string, moodle_database> */
    private array $connections = [];

    /** The area of the step, for what enters the store: the keys of Moodle do not say it. */
    private string $area = '';

    /** @var array<string, string> */
    private array $areas = [];

    /**
     * @param array<string, mixed> $suite
     * @param array<string, mixed> $case
     */
    public function __construct(private readonly array $suite, array $case, private readonly string $folder)
    {
        CaseClock::$now = CaseClock::START;
        Store::reset(in_array('list', array_column($case['steps'], 'area'), true));
        (new Tables())->create('source', ['area', 'item', 'customer', ['name' => 'content', 'type' => 'text']]);
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function write(array $step): array
    {
        $kept = 0;

        $this->in($step, function (Services $services) use ($step, &$kept): void {
            $row = self::row($step);
            $services->connection->delete('source', array_slice($row, 0, 3));
            $kept = $services->connection->insert('source', $row);

            if (($step['dies'] ?? null) === 'before_clear') {
                return;
            }

            $languages = is_array($step['value']) && ($this->suite['areas'][$step['area']]['vary'] ?? false) ? array_keys($step['value']) : [null];

            foreach ($languages as $language) {
                $services->areas->forget($this->area($step['area']), self::id($step['id'], $language), $step['customer'] ?? null);
            }

            if ($services->pool instanceof TagAwareCacheInterface) {
                $services->pool->invalidateTags([self::group($step['area'], $step['customer'] ?? null)]);
            }
        });

        // Who died after the commit left the row, and cleared nothing.
        return [isset($step['dies']) ? 'died' : 'written' => $kept > 0];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function read(array $step): array
    {
        $before = $this->sourceReads;

        try {
            $value = $this->in($step, fn (Services $services): mixed => $this->remember($services, $step));
        } catch (SourceDown) {
            return ['error' => 'source_down'];
        } catch (InvalidArgumentException $exception) {
            return ['error' => str_contains($exception->getMessage(), 'belongs to a customer') ? 'customer_required' : $exception->getMessage()];
        }

        return ['value' => $value, 'from' => $this->sourceReads > $before ? 'source' : 'cache', 'kept' => $this->entries($step['area']) !== []];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function clear(array $step): array
    {
        return ['cleared' => $this->services(self::OUTSIDE)->pool->clear()];
    }

    /**
     * Another plugin: its area is in the same server.
     *
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function neighbour(array $step): array
    {
        $neighbour = cache::make('local_cases', 'neighbour');

        if ($step['put'] ?? false) {
            $neighbour->set('theirs', 'theirs');
        }

        return ['present' => $neighbour->get('theirs') === 'theirs'];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function behind_our_back(array $step): array
    {
        global $DB;

        $row = self::row($step);
        $DB->delete_records('local_cases_source', array_slice($row, 0, 3));
        $DB->insert_record('local_cases_source', (object) $row);

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function wait(array $step): array
    {
        CaseClock::$now += $step['seconds'];

        return [];
    }

    /**
     * What the case does not say is not said to the library either.
     *
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function declare(array $step): array
    {
        $said = ['name' => $step['area'], 'accepts' => is_string(...)] + (isset($step['seconds']) ? ['seconds' => $step['seconds']] : []);

        try {
            match ($step['scope'] ?? null) {
                'customer' => CacheArea::ofCustomer(...$said),
                'shared' => CacheArea::shared(...$said),
                null => (new ReflectionClass(CacheArea::class))->getConstructor()?->isPublic() ? null : throw new Error('scope'),
            };
        } catch (ArgumentCountError $error) {
            return ['error' => str_contains($error->getMessage(), '($seconds) not passed') ? 'period_required' : $error->getMessage()];
        } catch (Error) {
            // Only the two names, ofCustomer() and shared(), make an area.
            return ['error' => 'scope_required'];
        }

        return ['error' => null];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function begin(array $step): array
    {
        $services = $this->services($step['by']);
        $fiber = new Fiber(static function () use ($services): void {
            $services->connection->transaction(static function (): void {
                for ($work = Fiber::suspend(); $work instanceof Closure; $work = Fiber::suspend($work()));

                if ($work === 'rollback') {
                    throw new LogicException('rollback');
                }
            });
        });
        $this->with($step['by'], $fiber->start(...));
        $this->open[$step['by']] = $fiber;

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function commit(array $step): array
    {
        $this->with($step['by'], fn () => $this->open[$step['by']]->resume('commit'));
        unset($this->open[$step['by']]);

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function rollback(array $step): array
    {
        try {
            $this->with($step['by'], fn () => $this->open[$step['by']]->resume('rollback'));
        } catch (LogicException) {
            unset($this->open[$step['by']]);
        }

        return [];
    }

    /**
     * It read the source, and did not store yet.
     *
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function slow_read(array $step): array
    {
        $fiber = new Fiber(fn (): mixed => $this->remember($this->services('slow'), $step, Fiber::suspend(...)));
        $fiber->start();
        $this->slow[$step['as_']] = [$fiber];

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function arrives(array $step): array
    {
        [$fiber] = $this->slow[$step['as_']];
        $fiber->resume();

        return ['value' => $fiber->getReturn()];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function spoil(array $step): array
    {
        $ids = $this->entries($step['area']) ?: throw new LogicException('There is no entry to spoil.');

        foreach ($ids as $id) {
            Store::$entries[$id]['value'] = serialize(['v' => $step['raw']] + unserialize(Store::$entries[$id]['value']));
        }

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function deploy(array $step): array
    {
        $this->format = $step['format'];

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function cache_server(array $step): array
    {
        [Store::$up, Store::$full] = [$step['up'], $step['full'] ?? false];

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function source_server(array $step): array
    {
        $this->sourceIsUp = $step['up'];

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function many(array $step): array
    {
        Store::$waited = 0;
        $answers = 0;
        $start = CaseClock::$now;

        for ($time = 0; $time < $step['times']; ++$time) {
            $answers += isset($this->read($step)['value']) ? 1 : 0;
            // The readings are spread over the pause of the cases.
            CaseClock::$now = $start + intdiv(($time + 1) * ($this->suite['pause_seconds'] - 1), $step['times']);
        }

        return ['answers' => $answers, 'waited_for_cache' => Store::$waited];
    }

    /**
     * Entries that are made at the same moment, and when each one ends. The pool
     * writes the hour beside the value: a store of Moodle has no period for one entry.
     *
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function spread(array $step): array
    {
        $period = $this->suite['areas'][$step['area']]['seconds'];

        for ($entry = 0; $entry < $step['entries']; ++$entry) {
            $made = ['id' => "e{$entry}", 'customer' => 'a', 'value' => 'made'] + $step;
            $this->write($made);
            $this->read($made);
        }

        $seconds = array_map(static fn (string $id): int => unserialize(Store::$entries[$id]['value'])['e'] - CaseClock::$now, $this->entries($step['area']));

        if (count($seconds) !== $step['entries'] || min($seconds) < $period * (1 - $this->suite['spread'])) {
            throw new LogicException('An entry is not there, or ends sooner than the cases say: ' . json_encode($seconds));
        }

        return [
            'ends_together' => count(array_unique($seconds)) === 1,
            // An entry with no end has zero for its hour.
            'over_the_period' => count(array_filter($seconds, static fn (int $kept): bool => $kept <= 0 || $kept > $period)),
        ];
    }

    /** @param array<string, mixed> $step */
    private function remember(Services $services, array $step, ?callable $afterTheSource = null): mixed
    {
        $load = function () use ($services, $step, $afterTheSource): mixed {
            ++$this->sourceReads;
            $value = $this->source($services, $step);

            if ($afterTheSource !== null) {
                $afterTheSource();
            }

            return $value;
        };
        $customer = $step['customer'] ?? null;

        if ($step['area'] !== 'list') {
            return $services->areas->remember($this->area($step['area']), self::id($step['id'], $step['vary'] ?? null), $load, $customer);
        }

        $area = $this->suite['areas']['list'];

        return $services->pool instanceof TagAwareCacheInterface
            ? $services->pool->get("list.{$customer}.{$step['id']}", static function (ItemInterface $item) use ($load, $area, $customer): mixed {
                $item->expiresAfter($area['seconds'])->tag(self::group($area['of'], $customer));

                return $load();
            })
            : throw new LogicException('The pool has no groups.');
    }

    /** @param array<string, mixed> $step */
    private function source(Services $services, array $step): mixed
    {
        if (!$this->sourceIsUp) {
            throw new SourceDown();
        }

        if ($step['area'] === 'list') {
            $rows = $services->connection->fetchAll('SELECT id, content FROM {local_cases_source} WHERE area = :area AND customer = :customer', ['area' => 'course', 'customer' => $step['customer']]);
            $values = array_map(static fn (array $row): mixed => json_decode($row['content'], true), $rows);
            sort($values);

            return $values;
        }

        $rows = $services->connection->fetchAll('SELECT id, content FROM {local_cases_source} WHERE area = :area AND item = :item AND customer = :customer', ['area' => $step['area'], 'item' => $step['id'], 'customer' => $step['customer'] ?? '']);
        $value = json_decode($rows[0]['content'] ?? 'null', true);

        return isset($step['vary']) ? $value[$step['vary']] ?? null : $value;
    }

    /**
     * What does not exist is kept too, as the areas of the cases say. A secret has
     * a shape that the area takes: to be of another shape is not to be a secret.
     */
    private function area(string $name): CacheArea
    {
        $area = $this->suite['areas'][$name];
        $accepts = static fn (mixed $value): bool => $value === null || is_string($value) || isset($value['secret']);

        return $area['scope'] === 'shared'
            ? CacheArea::shared($name, $area['seconds'], $accepts, $this->format)
            : CacheArea::ofCustomer($name, $area['seconds'], $accepts, $this->format);
    }

    /** @return list<string>|string */
    private static function id(string $id, ?string $language): array|string
    {
        return $language === null ? $id : [$id, $language];
    }

    private static function group(string $area, ?string $customer): string
    {
        return "group-of-{$area}-{$customer}";
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, string> the three that say which row it is come first
     */
    private static function row(array $step): array
    {
        return ['area' => $step['area'], 'item' => $step['id'], 'customer' => $step['customer'] ?? '', 'ref' => bin2hex(random_bytes(8)), 'content' => json_encode($step['value'], JSON_THROW_ON_ERROR)];
    }

    /** One connection for each one that works at the same time. Moodle has one for each process. */
    private function with(string $by, Closure $work): mixed
    {
        global $CFG, $DB;

        if ($by === self::OUTSIDE) {
            return $work();
        }

        if (!isset($this->connections[$by])) {
            $this->connections[$by] = moodle_database::get_driver_instance($CFG->dbtype, $CFG->dblibrary);
            $this->connections[$by]->connect($CFG->dbhost, $CFG->dbuser, $CFG->dbpass, $CFG->dbname, $CFG->prefix, $CFG->dboptions);
        }
        [$before, $DB] = [$DB, $this->connections[$by]];

        try {
            return $work();
        } finally {
            $DB = $before;
        }
    }

    /** @return list<string> the entries of one area */
    private function entries(string $area): array
    {
        foreach (array_keys(array_diff_key(Store::$entries, $this->areas)) as $id) {
            $this->areas[$id] = $this->area;
        }

        return array_keys(array_intersect(array_intersect_key($this->areas, Store::$entries), [$area]));
    }

    /**
     * @param array<string, mixed>     $step
     * @param Closure(Services): mixed $work
     */
    private function in(array $step, Closure $work): mixed
    {
        $by = $step['by'] ?? self::OUTSIDE;
        $services = $this->services($by);

        $this->entries('');
        $this->area = $step['area'];

        return isset($this->open[$by]) ? $this->with($by, fn (): mixed => $this->open[$by]->resume(static fn (): mixed => $work($services))) : $work($services);
    }

    private function services(string $by): Services
    {
        if (isset($this->services[$by])) {
            return $this->services[$by];
        }

        Services::$received = null;
        $application = Applications::start(
            projectDir: $this->folder,
            debug: false,
            authenticator: NoAuthenticator::None,
            accessDefault: AccessDefault::Public,
            environment: 'test',
            trustedHosts: ['^localhost$'],
            rateLimit: null,
        );
        $console = $application->console();
        $console->setAutoExit(false);
        $output = new BufferedOutput();
        $console->run(new ArrayInput(['command' => 'services']), $output);
        $this->applications[$by] = $application;

        return $this->services[$by] = Services::$received ?? throw new LogicException('The service received nothing: ' . $output->fetch());
    }
}
