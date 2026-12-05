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

use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Moodle\Runtime\HostCallback;
use Middag\Moodle\Runtime\Kernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The closed table of callbacks outside the kernel: the system callbacks the
 * library ships (tasks, the queue transport, event observers, the privacy
 * provider) read no request input, and a user callback decides through
 * `Kernel::decideForAction()`, the only access entry outside the kernel.
 *
 * @internal
 */
#[CoversNothing]
final class HostCallbackTableTest extends TestCase
{
    use SourceFiles;

    /** The system callbacks of the library. */
    private const string SYSTEM = '#^src/(Privacy|Bus|Domain/Task)/#';

    private const string REQUEST_INPUT = '/\$_(GET|POST|REQUEST|COOKIE|SERVER|FILES)\b|\b(optional_param|required_param|optional_param_array|required_param_array)\(|createFromGlobals|::request\(|RequestStack|getMainRequest|getCurrentRequest|decideForAction/';

    #[Test]
    public function userCallbacksAreGatedAndSystemCallbacksReadNoRequest(): void
    {
        $system = [];
        $readers = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match(self::SYSTEM, $path) !== 1) {
                continue;
            }

            $system[] = $path;

            if (preg_match(self::REQUEST_INPUT, self::codeOnly($code)) === 1) {
                $readers[] = $path;
            }
        }

        self::assertContains('src/Privacy/PrivacyProvider.php', $system);
        self::assertContains('src/Bus/MoodleHostEventBridge.php', $system);
        self::assertSame([], $readers, 'a system callback reads request input');

        // A user callback has one way to decide: the product kernel's gate.
        $decide = new ReflectionMethod(Kernel::class, 'decideForAction');
        self::assertTrue($decide->isPublic() && $decide->isStatic());
        self::assertSame(AccessOutcome::class, (string) $decide->getReturnType());

        // The callback helper only shields a boot failure; it grants nothing.
        $helper = self::codeOnly((string) file_get_contents((string) (new ReflectionClass(HostCallback::class))->getFileName()));
        self::assertDoesNotMatchRegularExpression('/decide\(|isGranted|has_capability|require_login|AccessOutcome::Granted/', $helper);
    }
}
