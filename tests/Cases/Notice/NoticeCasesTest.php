<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Notice;

use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Notice\NoticeAdapter;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;

/** @internal */
final class NoticeCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'notice';
    }

    protected static function known(): array
    {
        return self::ofTheFramework('r04', 'r17') + [
            'r19' => new Known(Outcome::NotHere, 'The library has no limit of requests inside Moodle: the one of the framework is of an application with no host. The signature refuses it.', [1 => ['status']]),
        ];
    }

    protected function adapter(array $suite, array $case, string $path): NoticeAdapter
    {
        return new NoticeAdapter($suite, $this->project->directory);
    }
}
