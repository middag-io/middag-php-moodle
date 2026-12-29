<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Line;

use Middag\Framework\Tests\Cases\CaseSet;
use Middag\Framework\Tests\Cases\Line\LineAdapter as Strategy;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use Middag\Moodle\Tests\Cases\Queue\QueueAdapter;

/** @internal */
final class LineCasesTest extends MoodleTestCase
{
    private ?QueueAdapter $queue = null;

    protected function tearDown(): void
    {
        $this->queue?->remove();
        parent::tearDown();
    }

    protected static function set(): string
    {
        return 'line';
    }

    protected static function application(): string
    {
        return __DIR__ . '/../Queue/App';
    }

    protected static function known(): array
    {
        return self::ofTheFramework('w10');
    }

    protected function adapter(array $suite, array $case, string $path): LineAdapter
    {
        $this->queue = new QueueAdapter(CaseSet::named('queue')->suite, ['steps' => []], $this->project->directory);

        return new LineAdapter($this->queue, new Strategy($this->project->directory));
    }
}
