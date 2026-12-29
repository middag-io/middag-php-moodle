<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Log;

use LogicException;
use Middag\Framework\Logging\LoggerFactory;
use Middag\Framework\Logging\Redactor\DefaultSecretRedactor;
use Middag\Framework\Logging\UnreadableValue;
use Middag\Framework\Tests\Cases\Log\App\src\Line;
use Middag\Framework\Tests\Cases\Log\LogAdapter as InTheFramework;
use Middag\Framework\Tests\Cases\RunningApplication;
use Middag\Framework\Tests\Cases\TemporaryProject;
use ReflectionMethod;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

/**
 * Writes the line of a step with the logger that a service of the plugin
 * receives, and reads it back from the log of the site.
 *
 * The other way in of the framework, a channel of {@see LoggerFactory}, is the
 * same code with no host.
 */
final class LogAdapter
{
    /** The words of the library, and the ones of the cases. */
    private const array MARKS = [DefaultSecretRedactor::REDACTED => '[redacted]', UnreadableValue::MARKER => '[unreadable]'];

    private int $step = 0;

    private readonly InTheFramework $log;

    /** @var array<string, RunningApplication> by the configuration of the log */
    private array $applications = [];

    /** @param array<string, mixed> $suite */
    public function __construct(array $suite, private readonly TemporaryProject $project)
    {
        $this->log = new InTheFramework($suite, InTheFramework::APPLICATION, $project);
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function write(array $step): array
    {
        Line::$names = $step['also'] ?? [];
        Line::$shapes = array_map(static fn (string $shape): string => "~{$shape}~", $step['shapes'] ?? []);
        Line::$level = $step['level'] === 'warn' ? 'warning' : $step['level'];
        Line::$message = $step['event'];
        Line::$fields = $this->ofTheFramework('fields', $step);
        Line::$request = $step['request'] ?? null;
        Line::$broken = ($step['output'] ?? '') === 'broken';
        Line::$reached = false;
        Line::$written = '';
        Line::$file = $this->project->directory . '/step-' . ++$this->step . '.log';
        // What the library says of its start goes to the log of the site, and not to the one of the step.
        $console = ($this->applications[$this->ofTheFramework('configuration')] ??= $this->ofTheFramework('start'))->console();
        $before = ini_set('error_log', Line::$file);

        try {
            $console->setAutoExit(false);
            $console->run(new ArrayInput(['command' => 'write']), new NullOutput());
        } finally {
            ini_set('error_log', (string) $before);
        }

        if (!Line::$reached) {
            throw new LogicException('The service did not reach the log: ' . @file_get_contents(Line::$file));
        }

        // Moodle writes the place of the call after the line of the step.
        $line = preg_match_all('/\] PHP Notice:  (\[middag\.\w+\] .*?\])\* line \d+ of /', Line::$written, $match) > 0 ? (string) end($match[1]) : '';

        return ['written' => $line !== '', 'broke' => !Line::$wentOn] + ($line === '' ? [] : self::read($line, Line::$fields));
    }

    /**
     * `[middag.error] event [name=value, other=value] [_trace={...}]`: an error is
     * only its text, and a value has no type, so what was written says if it was a
     * text. After `authorization` the comma goes with what is hidden.
     *
     * @param array<string, mixed> $given
     *
     * @return array<string, mixed>
     */
    public static function read(string $line, array $given): array
    {
        if (preg_match('/^\[middag\.(?<level>\w+)\] (?<message>.*?)(?: \[(?<pairs>.*)\])? \[_trace=(?<trace>\{.*\})\]$/', strtr($line, self::MARKS), $match) !== 1) {
            throw new LogicException("The line cannot be read: {$line}");
        }

        $names = implode('|', array_map(preg_quote(...), array_keys($given)));
        preg_match_all("/(?:^|,? )(?<name>{$names})=(?<value>.*?)(?=,? (?:{$names})=|$)/", $names === '' ? '' : $match['pairs'], $pairs, PREG_SET_ORDER);
        $fields = [];

        foreach ($pairs as ['name' => $name, 'value' => $value]) {
            $fields[$name] = is_string($given[$name]) ? $value : json_decode($value, true) ?? $value;
        }

        return ['level' => $match['level'] === 'warning' ? 'warn' : $match['level'], 'message' => $match['message'], 'fields' => $fields] + json_decode($match['trace'], true, 512, JSON_THROW_ON_ERROR);
    }

    /** What the other adapter does the same way: the values that a case describes, and the start of the application. */
    private function ofTheFramework(string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($this->log, $method))->invoke($this->log, ...$arguments);
    }
}
