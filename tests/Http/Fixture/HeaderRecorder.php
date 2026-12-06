<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Fixture;

/**
 * Stands in for PHP's header functions while a test runs: `header()` replaces
 * or appends as a web SAPI does, `headers_list()` answers what was queued, and
 * `headers_sent()` answers a state the test sets. The adapter's emitter calls
 * the functions of its own namespace, which the stubs in
 * `tests/stubs/areas/http-entry.php` route here while a recorder is active.
 *
 * @internal
 */
final class HeaderRecorder
{
    public static ?self $active = null;

    /** @var list<string> the queued header lines, in order */
    public array $lines = [];

    public ?int $status = null;

    /** @var null|array{0: string, 1: int} the file and line of earlier output, when headers were sent */
    public ?array $sent = null;

    /** @var list<string> */
    public array $calls = [];

    /**
     * @param list<string>                  $queued lines Moodle queued before the plugin ran
     * @param null|array{0: string, 1: int} $sent
     */
    public static function start(array $queued = [], ?array $sent = null): self
    {
        $recorder = new self();
        $recorder->lines = $queued;
        $recorder->sent = $sent;

        return self::$active = $recorder;
    }

    public static function stop(): void
    {
        self::$active = null;
    }

    public function header(string $line, bool $replace): void
    {
        $this->calls[] = ($replace ? 'replace ' : 'append ') . $line;

        if ($replace) {
            $name = strtolower(trim(explode(':', $line, 2)[0]));
            $this->lines = array_values(array_filter(
                $this->lines,
                static fn (string $queued): bool => strtolower(trim(explode(':', $queued, 2)[0])) !== $name,
            ));
        }

        $this->lines[] = $line;
    }

    /**
     * @return list<string> the values of one header, in order
     */
    public function values(string $name): array
    {
        $values = [];

        foreach ($this->lines as $line) {
            [$queued, $value] = array_pad(explode(':', $line, 2), 2, '');

            if (strtolower(trim($queued)) === strtolower($name)) {
                $values[] = trim($value);
            }
        }

        return $values;
    }
}
