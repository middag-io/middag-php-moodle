<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Database;

use Middag\Framework\Database\Conformance\SchemaIndexConformanceTestCase;
use Middag\Framework\Database\Contract\SchemaBuilderAdapterInterface;
use Middag\Moodle\Database\Schema\XmldbSchemaAdapter;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The framework's kit of the indexes against the tables of a real site. Moodle
 * gives its own names to them.
 *
 * @internal
 */
#[CoversClass(XmldbSchemaAdapter::class)]
final class SchemaIndexConformanceTest extends SchemaIndexConformanceTestCase
{
    protected function hostNamesTheIndexes(): bool
    {
        return true;
    }

    protected function createAdapter(): SchemaBuilderAdapterInterface
    {
        global $DB;

        return new XmldbSchemaAdapter($DB->get_manager(), $DB);
    }
}
