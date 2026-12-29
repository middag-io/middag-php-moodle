<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Injection;

use Middag\Framework\Tests\Cases\Injection\InjectionAdapter;
use Middag\Moodle\Tests\Cases\Host\CaseFacade;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;

/** @internal */
final class InjectionCasesTest extends MoodleTestCase
{
    private ?InjectionAdapter $adapter = null;

    protected function tearDown(): void
    {
        $this->adapter?->remove();
        parent::tearDown();
    }

    protected static function set(): string
    {
        return 'injection';
    }

    protected static function known(): array
    {
        return [];
    }

    protected function adapter(array $suite, array $case, string $path): InjectionAdapter
    {
        InjectionAdapter::$facadeBase = CaseFacade::class;

        return $this->adapter = new InjectionAdapter();
    }
}
