<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Architecture;

use Middag\Moodle\Http\EventListener\MoodlePreHandleListener;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Login, capability and CSRF are decided by the framework's gate alone: the
 * library has no listener, controller step or helper on the request path that
 * decides them. The Moodle strategies are the only callers of Moodle's checks.
 *
 * @internal
 */
final class NoAccessDecisionOutsideTheGateTest extends TestCase
{
    use SourceFiles;

    /** The one file allowed to call each check on the request path. */
    private const array ALLOWED = [
        'require_login(' => ['src/Http/Security/MoodleAuthenticator.php', 'src/Http/Controller/AbstractController.php'],
        'has_capability(' => ['src/Http/Inertia/InertiaSharedProps.php'],
        'confirm_sesskey(' => [],
        'require_sesskey(' => [],
        'require_capability(' => [],
        'AuthSupport::requireLogin' => [],
        'AuthSupport::isLoggedIn' => [],
        'AuthSupport::isGuest' => [],
        'SessionSupport::confirmSesskey' => [],
        'SessionSupport::requireSesskey' => [],
        'CapabilitySupport::' => ['src/Security/MoodleCapabilityChecker.php'],
        '->decide(' => ['src/Runtime/Kernel.php'],
        'KernelEvents::CONTROLLER,' => ['src/Runtime/Container/MoodleListenerPass.php'],
        'isGranted(' => ['src/Security/MoodleCapabilityChecker.php'],
    ];

    #[Test]
    public function onlyTheFrameworkListenerDecidesAccess(): void
    {
        $hits = [];

        foreach (self::sources() as $path => $code) {
            if (!preg_match('#^src/(Http|Runtime|Security)/#', $path) || str_starts_with($path, 'src/Http/Client/')) {
                continue;
            }

            $code = self::codeOnly($code);

            foreach (self::ALLOWED as $needle => $allowed) {
                if (str_contains($code, $needle) && !\in_array($path, $allowed, true)) {
                    $hits[] = $path . ': ' . $needle;
                }
            }
        }

        self::assertSame([], $hits);

        // The adapter listeners on kernel.controller are the pre-handle one and
        // the one that writes down what the gate decided, both below the gate
        // (128) and the reserved range (64 and above).
        self::assertLessThan(64, MoodlePreHandleListener::PRIORITY);
        self::assertLessThan(64, MoodleAuthenticator::GRANTED_PRIORITY);
    }
}
