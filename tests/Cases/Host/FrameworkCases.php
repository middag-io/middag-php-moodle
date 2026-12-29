<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

use Middag\Framework\Tests\Cases\CaseTestCase;
use ReflectionClass;

/** The cases of middag-io/framework, whose applications and adapters run here too. */
final class FrameworkCases
{
    public static function folder(): string
    {
        return dirname((string) (new ReflectionClass(CaseTestCase::class))->getFileName());
    }
}
