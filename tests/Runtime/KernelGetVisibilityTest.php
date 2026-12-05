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

use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

/**
 * Kernel::get() reads only public services; a private one throws a
 * not-found exception whose message names `middag.host_entry`.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelGetVisibilityTest extends KernelTestCase
{
    #[Test]
    public function aPrivateServiceThrowsNotFoundAndCitesTheTag(): void
    {
        try {
            ProductAKernel::get('fixture.private');
            self::fail('A private service must not be readable.');
        } catch (ServiceNotFoundException $serviceNotFoundException) {
            self::assertInstanceOf(NotFoundExceptionInterface::class, $serviceNotFoundException);
            self::assertStringContainsString('fixture.private', $serviceNotFoundException->getMessage());
            self::assertStringContainsString('middag.host_entry', $serviceNotFoundException->getMessage());
        }

        self::assertFalse(ProductAKernel::container()->has('fixture.private'));
    }
}
