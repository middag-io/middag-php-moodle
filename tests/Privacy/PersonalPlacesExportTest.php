<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Privacy;

use context;
use Middag\Framework\Privacy\PersonalData;
use Middag\Moodle\Privacy\PersonalPlaces;
use Middag\Moodle\Tests\Privacy\Fixture\SpyFile;
use Middag\Moodle\Tests\Privacy\Fixture\SpyLargePlace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * A large place is written in files of 500 items, and a file inside a list is
 * written as a file too.
 *
 * @internal
 */
#[CoversClass(PersonalPlaces::class)]
final class PersonalPlacesExportTest extends TestCase
{
    #[Test]
    public function aLargePlaceIsSplitAndANestedFileIsWritten(): void
    {
        unset($GLOBALS['__middag_test_privacy_data'], $GLOBALS['__middag_test_privacy_files']);
        $data = new PersonalData(new ServiceLocator(['spy.large' => static fn (): SpyLargePlace => new SpyLargePlace(new SpyFile('nested'))]));
        $context = new context(3);
        $context->instanceid = 3;

        (new PersonalPlaces($data))->export(3, $context);

        self::assertCount(500, $GLOBALS['__middag_test_privacy_data']['3/personaldata/spy.large/1']);
        self::assertSame([['attached' => ['file-1']]], $GLOBALS['__middag_test_privacy_data']['3/personaldata/spy.large/2']);
        self::assertSame('nested', $GLOBALS['__middag_test_privacy_files']['3/personaldata/spy.large/file-1']);
    }
}
