<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Database;

use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Tests\Cases\Host\App\src\Ports;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use Middag\Moodle\Tests\Cases\Host\PluginApplication;
use Middag\Moodle\Tests\Cases\Host\Tables;
use PHPUnit\Framework\Attributes\Test;

/** @internal */
final class DatabaseCasesTest extends MoodleTestCase
{
    /** A required field that is empty: Moodle gives the text of the server, with the value in it. */
    #[Test]
    public function theErrorOfTheDatabaseIsNotInTheMessageNorInTheLog(): void
    {
        $application = new PluginApplication($this->project->directory, ['environment' => 'prod']);
        (new Tables())->create('person', [['name' => 'email', 'type' => 'varchar', 'length' => 100], ['name' => 'phone', 'type' => 'varchar', 'length' => 20, 'notnull' => true]]);
        ini_set('error_log', $this->project->directory . '/error.log');

        try {
            $application->container()->get(Ports::class)->connection->execute('INSERT INTO {local_cases_person} (ref, email, phone) VALUES (:ref, :email, NULL)', ['ref' => 'p1', 'email' => 'ana@school.example']);
            self::fail('The field is required.');
        } catch (MiddagPersistenceException $exception) {
            $application->kernel::errorLogger()->error('It failed.', ['exception' => $exception]);
            self::assertStringNotContainsString('ana@school.example', $exception->getMessage());
        }

        $written = (string) file_get_contents($this->project->directory . '/error.log');
        self::assertStringContainsString('It failed.', $written);
        self::assertStringNotContainsString('ana@school.example', $written);
    }

    protected static function application(): string
    {
        return __DIR__ . '/../Host/App';
    }

    protected static function set(): string
    {
        return 'database';
    }

    protected static function known(): array
    {
        $ended = 'Nothing is written, and the error is the one of the statement with which the server ended the transaction. No code says that the transaction ended.';

        return self::ofTheFramework('d09') + [
            'd06' => new Known(Outcome::Fails, $ended, [2 => ['code']]),
            'd07' => new Known(Outcome::Fails, $ended, [2 => ['code']]),
        ];
    }

    protected function adapter(array $suite, array $case, string $path): DatabaseAdapter
    {
        return new DatabaseAdapter($suite, $case, $this->project->directory);
    }
}
