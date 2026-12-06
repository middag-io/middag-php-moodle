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

use core_privacy\local\request\approved_contextlist;
use Middag\Moodle\Privacy\PrivacyProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;

/**
 * The delegate mirrors the six request methods (user data and userlist) with the product's `Kernel`
 * class first, and holds no query.
 *
 * @internal
 */
#[CoversClass(PrivacyProvider::class)]
final class PrivacyProviderShapeTest extends TestCase
{
    #[Test]
    public function theSixRequestMethodsTakeTheKernelClassFirst(): void
    {
        foreach (['get_contexts_for_userid', 'export_user_data', 'delete_data_for_all_users_in_context', 'delete_data_for_user', 'get_users_in_context', 'delete_data_for_users'] as $name) {
            $method = new ReflectionMethod(PrivacyProvider::class, $name);
            $first = $method->getParameters()[0];

            self::assertTrue($method->isStatic() && $method->isPublic(), $name);
            self::assertSame('kernelClass', $first->getName(), $name);
            self::assertSame('string', (string) $first->getType(), $name);
        }

        self::assertSame(['kernelClass', 'contextlist'], array_map(
            static fn (ReflectionParameter $parameter): string => $parameter->getName(),
            (new ReflectionMethod(PrivacyProvider::class, 'export_user_data'))->getParameters(),
        ));
        self::assertSame(approved_contextlist::class, (string) (new ReflectionMethod(PrivacyProvider::class, 'export_user_data'))->getParameters()[1]->getType());
    }

    #[Test]
    public function theDelegateIsFinalAndHoldsNoQuery(): void
    {
        $class = new ReflectionClass(PrivacyProvider::class);
        $source = (string) file_get_contents((string) $class->getFileName());

        self::assertTrue($class->isFinal());
        self::assertSame([], $class->getProperties());
        self::assertDoesNotMatchRegularExpression('/\$DB\b|get_record|get_records|execute\(|QueryBuilder/', $source);
    }
}
