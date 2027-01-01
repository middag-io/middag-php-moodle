<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Privacy\Fixture;

use Middag\Framework\Privacy\Contract\PersonalDataPlaceInterface;
use Middag\Framework\Privacy\PlaceErasure;

/** @internal */
final class SpyPlace implements PersonalDataPlaceInterface
{
    /** @var list<int> */
    public static array $erased = [];

    public static function name(): string
    {
        return 'spy.place';
    }

    public function export(int|string $person): iterable
    {
        yield ['person' => $person, 'photo' => new SpyFile('bytes')];
    }

    public function erase(int|string $person): PlaceErasure
    {
        self::$erased[] = (int) $person;

        return PlaceErasure::of(1);
    }
}
