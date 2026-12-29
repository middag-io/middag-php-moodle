<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Queue;

use Middag\Framework\Tests\Cases\CaseSet;
use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use PHPUnit\Framework\Attributes\Test;

/** @internal */
final class QueueCasesTest extends MoodleTestCase
{
    private ?QueueAdapter $queue = null;

    protected function tearDown(): void
    {
        $this->queue?->remove();
        parent::tearDown();
    }

    #[Test]
    public function aLostWorkIsToldOnceWhenItRunsAgain(): void
    {
        $queue = $this->adapter(CaseSet::named('queue')->suite, ['steps' => []], '');
        $queue->enqueue(['at' => 0, 'id' => 'j1', 'type' => 'plain']);
        $first = $queue->claim(['at' => 1, 'id' => 'j1']);
        $queue->recover(['at' => 100]);
        $second = $queue->claim(['at' => 130, 'id' => 'j1']);
        $queue->recover(['at' => 230]);
        $third = $queue->claim(['at' => 350, 'id' => 'j1']);

        self::assertSame([
            ['attempt' => 1, 'warned' => [], 'may_have_happened' => []],
            ['attempt' => 2, 'warned' => ['plain'], 'may_have_happened' => ['plain']],
            ['attempt' => 3, 'warned' => [], 'may_have_happened' => []],
        ], [$first, $second, $third]);
    }

    protected static function set(): string
    {
        return 'queue';
    }

    protected static function known(): array
    {
        $later = 'Moodle finds the lost work, and puts it back in the line by itself. The library hears of it when the work begins again, and says there that it may have run: see the test above.';

        return [
            'q46' => new Known(Outcome::Fails, "{$later} Moodle also counts the tries, and gives twelve, so after the fourth the job still waits.", [3 => ['warned', 'may_have_happened'], 10 => ['skip']]),
            'q49' => new Known(Outcome::Fails, $later, [5 => ['may_have_happened']]),
            'q50' => new Known(Outcome::Fails, $later, [9 => ['may_have_happened']]),
        ];
    }

    protected function adapter(array $suite, array $case, string $path): QueueAdapter
    {
        return $this->queue = new QueueAdapter($suite, $case, $this->project->directory);
    }
}
