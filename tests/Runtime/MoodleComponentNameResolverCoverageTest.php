<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime;

use Middag\Framework\Kernel\Contract\ComponentNameResolverInterface;
use Middag\Moodle\Runtime\MoodleComponentNameResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The resolver answers the component its product's container gave it, so two
 * products in one process each answer their own.
 *
 * @internal
 */
#[CoversClass(MoodleComponentNameResolver::class)]
final class MoodleComponentNameResolverCoverageTest extends TestCase
{
    #[Test]
    public function implementsTheFrameworkContract(): void
    {
        self::assertInstanceOf(ComponentNameResolverInterface::class, new MoodleComponentNameResolver('local_example'));
    }

    #[Test]
    public function eachInstanceAnswersItsOwnComponent(): void
    {
        self::assertSame('local_example', (new MoodleComponentNameResolver('local_example'))->nativeComponent());
        self::assertSame('mod_widget', (new MoodleComponentNameResolver('mod_widget'))->nativeComponent());
    }
}
