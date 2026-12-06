<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Privacy;

use core_privacy\local\metadata\collection;
use Middag\Moodle\Privacy\PrivacyProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * `metadata()` adds the tables it receives, keeps no registry and runs no
 * repository or provider.
 *
 * @internal
 */
#[CoversClass(PrivacyProvider::class)]
final class PrivacyProviderMetadataTest extends TestCase
{
    #[Test]
    public function metadataAddsTheGivenTables(): void
    {
        $collection = new collection('local_example');

        $returned = PrivacyProvider::metadata($collection, [
            'local_example_items' => ['fields' => ['userid' => 'privacy:metadata:userid'], 'summary' => 'privacy:metadata:items'],
            'local_example_logs' => ['fields' => ['ip' => 'privacy:metadata:ip'], 'summary' => 'privacy:metadata:logs'],
        ]);

        self::assertSame($collection, $returned);
        self::assertSame(
            ['local_example_items' => ['fields' => ['userid' => 'privacy:metadata:userid'], 'summary' => 'privacy:metadata:items'], 'local_example_logs' => ['fields' => ['ip' => 'privacy:metadata:ip'], 'summary' => 'privacy:metadata:logs']],
            $collection->tables,
        );
    }

    #[Test]
    public function thereIsNoStaticRegistry(): void
    {
        $class = new ReflectionClass(PrivacyProvider::class);

        self::assertSame([], $class->getProperties());
        self::assertFalse($class->hasMethod('registerDataTable'));

        PrivacyProvider::metadata(new collection('a'), ['t' => ['fields' => [], 'summary' => 's']]);
        $other = new collection('b');
        PrivacyProvider::metadata($other, []);

        self::assertSame([], $other->tables, 'a call leaves nothing behind for the next one');
    }
}
