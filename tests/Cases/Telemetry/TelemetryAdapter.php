<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Telemetry;

use cache;
use DateTimeImmutable;
use LogicException;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Runtime\NoAuthenticator;
use Middag\Framework\Tests\Cases\Applications;
use Middag\Framework\Tests\Cases\RunningApplication;
use Middag\Framework\Tests\Cases\Telemetry\App\src\CaseClock;
use Middag\Framework\Tests\Cases\Telemetry\App\src\Services;
use Middag\Framework\Tests\Cases\TemporaryProject;
use Middag\Moodle\Logging\DebugLogCli;
use Middag\Moodle\Tests\Cases\Host\CaseKernel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpFoundation\Request;

/**
 * Writes with the loggers of the plugin in production, and reads the files back.
 * Two ways in for a line: the default logger, which goes to the log of the site,
 * and the log of a part, which is a channel of the logger factory.
 */
final class TelemetryAdapter
{
    public const string APPLICATION = 'application';

    public const string CHANNEL = 'channel';

    private string $version;

    private ?RunningApplication $application = null;

    private ?Services $services = null;

    /** @param array<string, mixed> $suite */
    public function __construct(private readonly array $suite, private readonly string $path, private readonly TemporaryProject $project)
    {
        $this->version = $suite['version'];
        CaseClock::$now = 0;
        // Which parts have debug on is in the cache of the site.
        cache::make('local_cases', 'app')->purge();
        // And the last version that started is a setting of the plugin.
        unset_config('middag_started_version', 'local_cases');
        ini_set('error_log', $project->directory . '/php.log');
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function debug_line(array $step): array
    {
        $this->anotherProcess();

        return ['written' => $this->written(fn () => $this->services()->parts->forChannel($step['part'])->debug('detail')) !== []];
    }

    /**
     * The command that a person runs.
     *
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function debug_on(array $step): array
    {
        $this->anotherProcess();
        $this->application();
        $output = new BufferedOutput();
        $code = DebugLogCli::run(CaseKernel::current(), ['log.php', $step['part'], ...isset($step['seconds']) ? ['--minutes=' . intdiv($step['seconds'], 60)] : []], $output);
        $answer = trim($output->fetch());

        if ($code === 0 && preg_match('/is on until (\S+)\./', $answer, $match) === 1) {
            return ['until' => (new DateTimeImmutable($match[1]))->getTimestamp()];
        }

        return match (true) {
            str_contains($answer, 'Say for how long') => ['error' => 'end_required'],
            preg_match('/from 1 to (\d+) seconds/', $answer, $match) === 1 => ['error' => 'too_long', 'largest' => (int) $match[1]],
            default => throw new LogicException("The command said: {$answer}"),
        };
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
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function signal(array $step): array
    {
        return self::read($this->written(fn () => $this->logger('orders')->warning('order_paid'))[0] ?? '')['trace'];
    }

    /**
     * Another process of the application, with that version, receives a request.
     *
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function start(array $step): array
    {
        $this->version = $step['version'];
        // The upgrade of Moodle ran, as far as the plugin sees.
        $installed = get_config('local_cases', 'version');
        set_config('version', $this->version, 'local_cases');
        $this->anotherProcess();
        // The start itself writes the mark, before the request.
        $before = substr_count($this->files(), 'version_started');

        try {
            $this->application()->handle(Request::create('/'));
        } finally {
            set_config('version', $installed, 'local_cases');
        }

        return ['marked' => substr_count($this->files(), 'version_started') > $before];
    }

    /** What one says to the application, the next one finds only in what the library keeps. */
    private function anotherProcess(): void
    {
        $this->application = null;
        $this->services = null;
    }

    private function logger(string $part): LoggerInterface
    {
        return $this->path === self::APPLICATION ? $this->services()->logger : $this->services()->parts->forChannel($part);
    }

    /** @return list<string> the lines that came to the files while the work ran */
    private function written(callable $work): array
    {
        $this->services();
        $before = $this->files();
        $work();
        $lines = explode("\n", substr($this->files(), strlen($before)));

        // Moodle writes who called after the line, in others that begin with a star.
        return array_values(array_filter($lines, static fn (string $line): bool => $line !== '' && !str_starts_with($line, '* ')));
    }

    private function files(): string
    {
        $files = [$this->project->directory . '/php.log', ...glob($this->project->directory . '/logs/*/*/*.log') ?: []];

        return implode('', array_map(static fn (string $file): string => is_file($file) ? (string) file_get_contents($file) : '', $files));
    }

    /** @return array{level: null|string, fields: array<string, mixed>, trace: array<string, mixed>} */
    private static function read(string $line): array
    {
        // The line of the logger of Moodle.
        if (preg_match('/ \[_trace=(?<trace>\{.*?\})\]/', $line, $match) === 1) {
            return ['trace' => json_decode($match['trace'], true, 512, JSON_THROW_ON_ERROR)];
        }

        if (preg_match('/(?<level>DEBUG|INFO|WARNING|ERROR): [a-z_]+ ?(?<rest>\{.*)$/', $line, $match) !== 1) {
            return ['level' => null, 'fields' => [], 'trace' => []];
        }

        // The fields and what the line carries are one object in the default
        // logger, and two in a channel.
        $rest = preg_replace('/ \[\]$/', '', $match['rest']);
        $parts = json_decode('[' . preg_replace('/\} \{(?="requestId")/', '},{', (string) $rest) . ']', true, 512, JSON_THROW_ON_ERROR);
        $trace = $parts[0]['_trace'] ?? end($parts);

        return [
            'level' => ['WARNING' => 'warn'][$match['level']] ?? strtolower($match['level']),
            'fields' => $parts[0],
            'trace' => $trace,
        ];
    }

    private function services(): Services
    {
        if (!$this->services instanceof Services) {
            $this->console()->run(['command' => 'services']);
            $this->services = Services::$received;
        }

        return $this->services;
    }

    private function console(): ApplicationTester
    {
        $console = $this->application()->console();
        $console->setAutoExit(false);

        return new ApplicationTester($console);
    }

    private function application(): RunningApplication
    {
        return $this->application ??= Applications::start(
            projectDir: $this->project->directory,
            debug: false,
            authenticator: NoAuthenticator::None,
            accessDefault: AccessDefault::Public,
            environment: $this->suite['environment'],
            trustedHosts: ['^localhost$'],
            rateLimit: null,
            version: $this->version,
        );
    }
}
