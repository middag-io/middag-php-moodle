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
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * A redirect is a `RedirectResponse` that goes out with `Location`; the
 * kernel never calls Moodle's `redirect()`, which prints a page, closes the
 * session and ends the process.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelRedirectTest extends EntryTestCase
{
    #[Test]
    public function aRedirectIsAResponseWithLocationAndMoodlesRedirectIsNeverCalled(): void
    {
        unset($GLOBALS['__middag_test_redirect_called']);
        $this->runAsProductA('/redirect');

        $response = ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(302, $response->getStatusCode());
        self::assertSame('https://elsewhere.example/target', $response->headers->get('Location'));
        self::assertArrayNotHasKey('__middag_test_redirect_called', $GLOBALS);
    }

    #[Test]
    public function theEntryEmitsTheRedirectWithItsLocation(): void
    {
        $this->runAsProductA('/redirect');

        ob_start();
        ProductAKernel::handle('/local/producta/index.php');
        ob_end_clean();

        self::assertSame(302, $this->headers->status);
        self::assertSame(['https://elsewhere.example/target'], $this->headers->values('Location'));
    }
}
