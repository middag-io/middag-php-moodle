<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\PersonalData;

use Middag\Framework\Tests\Cases\PersonalData\PersonalDataAdapter;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;

/** @internal */
final class PersonalDataCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'personal-data';
    }

    protected static function known(): array
    {
        return self::ofTheFramework('p07', 'p08', 'p13');
    }

    protected function adapter(array $suite, array $case, string $path): PersonalDataAdapter
    {
        return new PersonalDataAdapter($suite, $this->project->directory);
    }
}
