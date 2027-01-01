<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

trait ReadsTheCacheInAnotherProcess
{
    /**
     * @return list<mixed> the value of each key, as a new process of the site reads it
     */
    private static function inAnotherProcess(string ...$keys): array
    {
        $process = proc_open(['timeout', '120', PHP_BINARY, __DIR__ . '/../Probe/cache-read.php', ...$keys], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), $output . $errors);

        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    }
}
