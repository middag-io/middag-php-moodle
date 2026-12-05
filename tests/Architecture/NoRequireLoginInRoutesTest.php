<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Architecture;

use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * `require_login()` is called by the authenticator (login at system context)
 * and by the base controller's `preHandle()` (the course and enrolment check),
 * and by nothing else on a route.
 *
 * @internal
 */
#[CoversNothing]
final class NoRequireLoginInRoutesTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function onlyTheAuthenticatorAndPreHandleCallRequireLogin(): void
    {
        $callers = [];

        foreach (self::sources() as $path => $code) {
            if ($path === 'src/Support/AuthSupport.php') {
                // The thin wrapper of Moodle's API; nothing on a route calls it.
                continue;
            }

            if (str_contains(self::codeOnly($code), 'require_login(')) {
                $callers[] = $path;
            }
        }

        self::assertSame(['src/Http/Controller/AbstractController.php', 'src/Http/Security/MoodleAuthenticator.php'], $callers);

        self::assertStringContainsString('require_login(', $this->body(new ReflectionMethod(AbstractController::class, 'preHandle')));
        self::assertSame(1, substr_count(self::codeOnly((string) file_get_contents((string) (new ReflectionClass(AbstractController::class))->getFileName())), 'require_login('));
        self::assertStringContainsString('require_login(null, false, null, false, true)', $this->body(new ReflectionMethod(MoodleAuthenticator::class, 'loginCheck')));

        foreach (self::sources() as $path => $code) {
            self::assertStringNotContainsString('AuthSupport::requireLogin', self::codeOnly($code), $path);
        }
    }

    private function body(ReflectionMethod $method): string
    {
        $lines = file((string) $method->getFileName()) ?: [];

        return implode('', \array_slice($lines, (int) $method->getStartLine() - 1, (int) $method->getEndLine() - (int) $method->getStartLine() + 1));
    }
}
