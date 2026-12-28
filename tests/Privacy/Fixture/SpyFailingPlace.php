<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Privacy\Fixture;

use Middag\Framework\Privacy\Contract\PersonalDataPlaceInterface;
use Middag\Framework\Privacy\PlaceErasure;
use RuntimeException;

/** @internal */
final class SpyFailingPlace implements PersonalDataPlaceInterface
{
    public static function name(): string
    {
        return 'spy.failing';
    }

    public function export(int|string $person): iterable
    {
        throw new RuntimeException('cannot read');
    }

    public function erase(int|string $person): PlaceErasure
    {
        throw new RuntimeException('cannot erase');
    }
}
