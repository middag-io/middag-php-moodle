<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

/**
 * Installs the entry composition for the second fixture product.
 *
 * @internal
 */
final class ProductBComposition
{
    public static function install(): void
    {
        EntryComposition::install(ProductBKernel::class, 'local_productb');
    }
}
