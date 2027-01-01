<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

use LogicException;

/**
 * One process of the site, such as its cron, that begins at the second of the
 * case: the clock of that process alone is moved, by libfaketime.
 *
 * The work of a case says that it began in a file, and goes on until the test
 * says how it ends: see {@see HeldWork}.
 */
final class SiteProcess
{
    /** What this process says of a work that it began. @var null|array<string, mixed> */
    public ?array $begun = null;

    /** @var list<string> */
    private array $ended = [];

    /** @var resource */
    private $process;

    private readonly int $id;

    private readonly string $output;

    private readonly string $clock;

    private readonly float $started;

    private ?int $code = null;

    /** @param list<string> $arguments the script, from the folder of Moodle or whole, and what it receives */
    public function __construct(private readonly string $folder, int $at, array $arguments)
    {
        $script = $arguments[0][0] === '/' ? $arguments[0] : dirname(self::lib()) . '/' . $arguments[0];

        if (!is_file($script)) {
            $script = getenv('MIDDAG_MOODLE_ROOT') . "/{$arguments[0]}";
        }
        // Moodle stops a cron that began before the last time that its caches were cleared, and here that is in the present.
        set_config('scheduledtaskreset', 0);
        $this->output = "{$folder}/process-" . bin2hex(random_bytes(4));
        $this->clock = "{$this->output}-clock";
        $this->started = microtime(true);
        $this->at($at);
        $process = proc_open([PHP_BINARY, $script, ...array_slice($arguments, 1)], [1 => ['file', $this->output, 'w'], 2 => ['file', $this->output, 'a']], $pipes, null, [
            'LD_PRELOAD' => (glob('/usr/lib/*/faketime/libfaketime.so.1') ?: [''])[0],
            // The clock almost stands still, and only the test moves it. PHP waits for it to move to make a unique name.
            'FAKETIME_TIMESTAMP_FILE' => $this->clock,
            'FAKETIME_NO_CACHE' => '1',
            'FAKETIME_DONT_FAKE_MONOTONIC' => '1',
            'TZ' => 'UTC',
        ] + getenv());

        if ($process === false) {
            throw new LogicException('The process did not start.');
        }
        $this->process = $process;
        $this->id = proc_get_status($process)['pid'];
        $this->wait();
    }

    /** What the processes of this case start. @param array<string, mixed> $options */
    public static function application(string $projectDir, array $options): void
    {
        global $CFG, $DB;

        // What another case left in the queue is not of this one.
        $DB->delete_records('task_adhoc');
        file_put_contents($CFG->dataroot . '/cases-application', serialize([$projectDir, $options]));
    }

    /** What the config.php of the site says for them. @param array<string, mixed> $settings */
    public static function settings(array $settings): void
    {
        global $CFG;

        $file = $CFG->dataroot . '/cases-config.php';

        $environment = $settings['environment'] ?? null;
        unset($settings['environment']);

        if ($settings === [] && $environment === null) {
            @unlink($file);

            return;
        }
        file_put_contents($file, '<?php return static function (stdClass $CFG): void { ' . ($environment === null ? '' : 'putenv(' . var_export("MIDDAG_ENV={$environment}", true) . '); ') . 'foreach (' . var_export($settings, true) . ' as $name => $value) { $CFG->{$name} = $value; } };');
    }

    /** The work ends at this second, and so does the process, unless it finds another one. @param array<string, mixed> $how */
    public function end(int $at, array $how = []): void
    {
        $this->at($at);
        $file = $this->begun['file'] ?? throw new LogicException('Nothing runs in this process.');
        $this->begun = null;
        $this->ended[] = $file;
        file_put_contents("{$file}.end", json_encode($how, JSON_THROW_ON_ERROR));
        $this->wait();
    }

    public function die(): void
    {
        if ($this->runs()) {
            posix_kill($this->id, SIGKILL);

            while ($this->runs()) {
                usleep(2_000);
            }
        }
        $this->begun = null;
    }

    /** Asks it to stop, as who publishes a new version does. */
    public function stop(): void
    {
        posix_kill($this->id, SIGTERM);
        usleep(200_000);
    }

    public function runs(): bool
    {
        if ($this->code === null) {
            $status = proc_get_status($this->process);
            $this->code = $status['running'] ? null : $status['exitcode'];
        }

        return $this->code === null;
    }

    public function code(): ?int
    {
        return $this->runs() ? null : $this->code;
    }

    public function output(): string
    {
        return (string) file_get_contents($this->output);
    }

    private function at(int $second): void
    {
        file_put_contents("{$this->clock}.new", sprintf('%+.3F x0.001', $second + 0.2 - $this->started));
        rename("{$this->clock}.new", $this->clock);
    }

    /** Until a work begins in it, or until it ends. */
    private function wait(): void
    {
        for ($tries = 0; $tries < 3_000; ++$tries) {
            $running = $this->runs();

            foreach (glob("{$this->folder}/begun-{$this->id}-*.json") ?: [] as $file) {
                if (!in_array($file, $this->ended, true)) {
                    $this->begun = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) + ['file' => $file];

                    return;
                }
            }

            if (!$running) {
                return;
            }
            usleep(5_000);
        }

        throw new LogicException('The process did not say anything: ' . $this->output());
    }

    private static function lib(): string
    {
        global $CFG;

        return $CFG->libdir;
    }
}
