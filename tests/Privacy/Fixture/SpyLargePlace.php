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

use Middag\Framework\Filesystem\Contract\OpenFileInterface;
use Middag\Framework\Privacy\Contract\PersonalDataPlaceInterface;
use Middag\Framework\Privacy\PlaceErasure;

/** @internal */
final readonly class SpyLargePlace implements PersonalDataPlaceInterface
{
    public function __construct(private OpenFileInterface $file) {}

    public static function name(): string
    {
        return 'spy.large';
    }

    public function export(int|string $person): iterable
    {
        for ($i = 0; $i < 500; ++$i) {
            yield ['row' => $i];
        }

        yield ['attached' => [$this->file]];
    }

    public function erase(int|string $person): PlaceErasure
    {
        return PlaceErasure::nothing();
    }
}
