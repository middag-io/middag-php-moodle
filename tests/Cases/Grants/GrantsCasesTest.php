<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Grants;

use Middag\Framework\Tests\Cases\CaseSet;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use PHPUnit\Framework\Attributes\Test;

/** @internal */
final class GrantsCasesTest extends MoodleTestCase
{
    private ?GrantsAdapter $grants = null;

    protected function tearDown(): void
    {
        $this->grants?->remove();
        parent::tearDown();
    }

    #[Test]
    public function theAnswerSaysWhy(): void
    {
        $adapter = $this->adapter(CaseSet::named('grants')->suite, [], '');

        self::assertSame(['status' => 409, 'code' => 'conflict', 'why' => 'It is published, and is not written any more.'], $adapter->open(['thing' => 'd3', 'action' => 'doc.write']));
    }

    protected static function set(): string
    {
        return 'grants';
    }

    protected static function known(): array
    {
        return self::ofTheFramework('g17');
    }

    protected function adapter(array $suite, array $case, string $path): GrantsAdapter
    {
        return $this->grants = new GrantsAdapter($suite, $this->project->directory);
    }
}
