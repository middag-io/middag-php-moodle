<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Database;

use dml_exception;
use InvalidArgumentException;
use LogicException;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Database\Contract\TransactionManagerInterface;
use Middag\Framework\Database\OutsideInTransactionException;
use Middag\Framework\Database\Schema\SchemaBuilder;
use Middag\Framework\Exception\MiddagDuplicateRecordException;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Framework\Persistence\Query\QueryBuilder;
use Middag\Framework\Tests\Cases\Applications;
use Middag\Framework\Tests\Cases\Database\CaseMigrations;
use Middag\Framework\Tests\Cases\Database\Refusal;
use Middag\Framework\Tests\Cases\RunningApplication;
use Middag\Moodle\Persistence\VersionTracker;
use Middag\Moodle\Tests\Cases\Host\App\src\Ports;
use Middag\Moodle\Tests\Cases\Host\CaseKernel;
use Middag\Moodle\Tests\Cases\Host\Tables;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Throwable;

/** Runs the steps of a case on the connection that a service of the plugin receives. */
final class DatabaseAdapter
{
    private readonly RunningApplication $application;

    private readonly ConnectionAdapterInterface $connection;

    private readonly TransactionManagerInterface $transactions;

    private readonly MailerInterface $mailer;

    private readonly Tables $tables;

    private readonly VersionTracker $version;

    /** @var list<string> the calls to other systems that happened in this write */
    private array $called = [];

    /**
     * @param array<string, mixed> $suite
     * @param array<string, mixed> $case
     */
    public function __construct(private readonly array $suite, array $case, string $folder)
    {
        $this->application = Applications::start(projectDir: $folder, environment: 'test');
        $ports = $this->application->container()->get(Ports::class);
        [$this->connection, $this->transactions, $this->mailer] = [$ports->connection, $ports->transactions, $ports->mailer];
        $this->tables = new Tables();
        $this->version = new VersionTracker(CaseKernel::COMPONENT, 'case_tables');
        $this->version->setVersion(0);
        $this->tables->create('lock', []);
        array_map(static fn (string $ref): int => $ports->connection->insert('lock', ['ref' => $ref]), ['one', 'two']);

        if (!($case['empty'] ?? false)) {
            $this->migrate(['files' => ['0001_base']]);
        }
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function write(array $step): array
    {
        $this->called = [];

        try {
            $this->connection->transaction(function (ConnectionAdapterInterface $connection) use ($step): void {
                // What goes outside waits for the commit, by the operation of the library.
                foreach ($step['then'] ?? [] as $name) {
                    $this->transactions->afterCommit(fn () => $this->callOutside($name));
                }

                $this->steps($connection, $step['steps']);
            });
        } catch (Throwable $throwable) {
            return ['result' => 'undone', 'called' => $this->called] + self::code($throwable);
        }

        return ['result' => 'done', 'called' => $this->called];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function get(array $step): array
    {
        return $this->connection->find($step['table'], ['ref' => $step['id']]) ?? ['missing' => true];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function migrate(array $step): array
    {
        $migrations = [];

        foreach ($step['files'] as $file) {
            // The code of the plugin writes the name of a table as Moodle asks.
            $migrations[(int) $file] = array_map(static fn (array $one): array => ['table' => self::written($one['table'])] + $one, $this->suite['migrations'][$file]['steps']);
        }

        // The order of the code is of the application. The library says from which version, and if anything runs.
        ksort($migrations);

        $builder = new SchemaBuilder();

        foreach (self::columnsAfter(array_map(fn (string $file): array => $this->suite['migrations'][$file]['steps'], $step['files'])) as $name => $columns) {
            $builder->register(Tables::described($name, $columns));
        }

        $runner = new CaseMigrations($builder, $this->tables->builder(), $this->version, $this->connection, $migrations, $step['dies_after'] ?? null);
        $before = $this->inPlace($step['files']);
        $error = null;

        try {
            $runner->upgradeTo(max(array_keys($migrations)));
        } catch (Refusal $refusal) {
            $error = $refusal->getMessage();
        }

        $applied = array_values(array_diff($this->inPlace($step['files']), $before));
        sort($applied);

        // With everything in place, the library does not call the code of the application again.
        return ['error' => $error, 'applied' => $applied === [] && $error === null && $runner->ran ? ['nothing new, and it ran'] : $applied];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function version(array $step): array
    {
        foreach (array_keys($this->suite['migrations']) as $file) {
            if ((int) $file === $this->version->getVersion()) {
                return ['version' => $file];
            }
        }

        return ['version' => null];
    }

    /**
     * The migrations that the database has, and that the library recorded. The
     * structure is read by Moodle, and not by the library.
     *
     * @param list<string> $files
     *
     * @return list<string>
     */
    private function inPlace(array $files): array
    {
        global $DB;

        return array_values(array_filter($files, function (string $file) use ($DB): bool {
            foreach (self::columnsAfter([$this->suite['migrations'][$file]['steps']]) as $table => $columns) {
                $name = CaseKernel::COMPONENT . "_{$table}";

                if (!in_array($name, $DB->get_tables(false), true) || array_diff($columns, array_keys($DB->get_columns($name, false))) !== []) {
                    return false;
                }
            }

            return $this->version->getVersion() >= (int) $file;
        }));
    }

    /**
     * @param list<list<array<string, mixed>>> $migrations
     *
     * @return array<string, list<string>> the columns that they bring, by table
     */
    private static function columnsAfter(array $migrations): array
    {
        $tables = [];

        foreach (array_merge(...$migrations) as $step) {
            $tables[$step['table']] = [...$tables[$step['table']] ?? [], ...match ($step['do']) {
                'add_table' => $step['columns'],
                'add_column' => [$step['column']],
                default => [],
            }];
        }

        return $tables;
    }

    private static function written(string $table): string
    {
        return '{' . CaseKernel::COMPONENT . "_{$table}}";
    }

    /** @param list<array<string, mixed>> $steps */
    private function steps(ConnectionAdapterInterface $connection, array $steps): void
    {
        foreach ($steps as $step) {
            match ($step['do']) {
                'inner' => $this->inner($connection, $step),
                'insert' => $this->insert($connection, $step),
                'change' => $this->change($connection, $step),
                'remove' => $this->remove($connection, $step),
                'remove_all' => (new QueryBuilder($step['table'], $connection))->deleteAll(),
                'fail' => throw new Refusal($step['code']),
                'outside' => $this->callOutside($step['name']),
                // The server does it, and the code goes on as if nothing happened.
                'ended_by_database' => $this->loseADeadlock($connection),
            };
        }
    }

    private function loseADeadlock(ConnectionAdapterInterface $connection): void
    {
        global $DB;

        if ($DB->get_dbfamily() === 'postgres') {
            $DB->execute("SET deadlock_timeout = '100ms'");
        }
        $change = static fn (string $ref): int => $connection->execute('UPDATE {local_cases_lock} SET ref = :new WHERE ref = :old', ['new' => "{$ref}-mine", 'old' => $ref]);
        $change('one');
        $peer = proc_open([PHP_BINARY, __DIR__ . '/deadlock.php'], [1 => ['pipe', 'w']], $pipes);

        if ($peer === false || fgets($pipes[1]) !== "ready\n") {
            throw new LogicException('The other process did not start.');
        }
        usleep(300_000);

        try {
            $change('two');
        } catch (MiddagPersistenceException) {
            return;
        }

        throw new LogicException('The server ended the other transaction.');
    }

    /** @param array<string, mixed> $step */
    private function inner(ConnectionAdapterInterface $connection, array $step): void
    {
        try {
            $connection->transaction(fn (ConnectionAdapterInterface $inner) => $this->steps($inner, $step['steps']));
        } catch (Throwable $throwable) {
            if (!($step['caught'] ?? false)) {
                throw $throwable;
            }
        }
    }

    /** @param array<string, mixed> $step */
    private function insert(ConnectionAdapterInterface $connection, array $step): void
    {
        $row = ['ref' => $step['id']] + $step['set'];

        if ($step['if_absent'] ?? false) {
            (new QueryBuilder($step['table'], $connection))->upsert([$row], 'ref', []);
        } else {
            $connection->insert($step['table'], $row);
        }
    }

    /** @param array<string, mixed> $step */
    private function change(ConnectionAdapterInterface $connection, array $step): void
    {
        $query = (new QueryBuilder($step['table'], $connection))->where('ref', $step['id']);

        foreach ($step['where'] ?? [] as $column => $value) {
            $query->where($column, $value);
        }

        $changed = $query->update($step['set']);

        // The library says how many. To compare is of the product, and so is the code.
        if (isset($step['rows']) && $changed !== $step['rows']) {
            throw new Refusal($step['code'] ?? 'no code');
        }
    }

    /**
     * The two operations of the library that remove. One that accepts is enough to fail.
     *
     * @param array<string, mixed> $step
     */
    private function remove(ConnectionAdapterInterface $connection, array $step): void
    {
        $query = new QueryBuilder($step['table'], $connection);

        foreach ($step['where'] as $column => $value) {
            $query->where($column, $value);
        }

        try {
            $query->delete();
        } catch (LogicException) {
            $connection->delete($step['table'], $step['where']);
        }
    }

    private function callOutside(string $name): void
    {
        $this->mailer->send((new Email())->from('from@school.example')->to('to@school.example')->text($name));
        $this->called[] = $GLOBALS['DB']->is_transaction_started() ? "{$name}, before the commit" : $name;
    }

    /**
     * The library says the kind of error with a class, and these are the codes of the cases.
     *
     * @return array{code: string, text?: null|string}
     */
    private static function code(Throwable $throwable): array
    {
        $message = $throwable->getMessage();
        $previous = $throwable->getPrevious();
        $driver = $previous instanceof dml_exception ? (string) $previous->error : ($previous?->getMessage() ?? '');
        $text = $driver !== '' && str_contains($message, $driver) ? $message : null;

        return match (true) {
            $throwable instanceof Refusal => ['code' => $message],
            $throwable instanceof OutsideInTransactionException => ['code' => $throwable->getErrorCode()],
            $throwable instanceof InvalidArgumentException => ['code' => 'name_invalid'],
            $throwable instanceof MiddagDuplicateRecordException => ['code' => 'repeated', 'text' => $text],
            !$throwable instanceof MiddagPersistenceException => ['code' => $throwable::class, 'text' => $message],
            str_contains($message, 'refusing to delete all rows') => ['code' => 'condition_required'],
            str_contains($message, 'The database ended the transaction') => ['code' => 'transaction_ended'],
            default => ['code' => 'database_error', 'text' => $text],
        };
    }
}
