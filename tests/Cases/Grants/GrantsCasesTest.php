<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Grants;

use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;

/** @internal */
final class GrantsCasesTest extends MoodleTestCase
{
    private ?GrantsAdapter $grants = null;

    protected function tearDown(): void
    {
        $this->grants?->remove();
        parent::tearDown();
    }

    protected static function set(): string
    {
        return 'grants';
    }

    protected static function known(): array
    {
        return [];
    }

    protected function adapter(array $suite, array $case, string $path): GrantsAdapter
    {
        return $this->grants = new GrantsAdapter($suite);
    }
}
