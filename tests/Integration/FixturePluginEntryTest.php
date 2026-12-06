<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Moodle\Runtime\HostCallback;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * The fixture plugins' entry points (index.php, lib.php callbacks, the native
 * route and the task) reach the library only through static methods of the
 * product's own Kernel; the pluginfile callback decides with
 * decideForAction() and answers false on a refusal, as PluginfileGateTest
 * proves over HTTP.
 *
 * @internal
 */
#[CoversNothing]
final class FixturePluginEntryTest extends MoodleSiteTestCase
{
    private const array ENTRIES = ['index.php', 'lib.php', 'classes/route/api/proxy.php', 'classes/task/queue_task.php'];

    #[Test]
    public function entriesCallOnlyTheProductKernel(): void
    {
        foreach (['local_fixtureone', 'local_fixturetwo'] as $component) {
            foreach (self::ENTRIES as $entry) {
                $file = __DIR__ . '/../Integration/fixtures/' . $component . '/' . $entry;
                $tokens = PhpToken::tokenize((string) file_get_contents($file));

                foreach ($tokens as $index => $token) {
                    // No object of the library is built in an entry, and no static
                    // call goes to a library class other than the bridge's.
                    if ($token->is(T_NEW)) {
                        self::fail(sprintf('%s/%s builds an object', $component, $entry));
                    }

                    if ($token->is(T_DOUBLE_COLON)) {
                        $class = $this->previousName($tokens, $index);
                        self::assertContains(
                            $class,
                            ['Kernel', $component . '\app\Kernel', 'HomeController', $component . '\app\HomeController', 'RouterBridgeSupport', 'AccessOutcome', AccessOutcome::class, Kernel::class, 'HostCallback', HostCallback::class],
                            sprintf('%s/%s calls %s statically', $component, $entry, $class),
                        );
                    }
                }
            }
        }
    }

    #[Test]
    public function thePluginfileExampleFollowsTheReaderContract(): void
    {
        $code = (string) file_get_contents(__DIR__ . '/../Integration/fixtures/local_fixtureone/lib.php');

        self::assertStringContainsString('Kernel::decideForAction(', $code);
        self::assertMatchesRegularExpression('/!== AccessOutcome::Granted\) \{\s*return false;/', $code);
        self::assertLessThan(strpos($code, 'get_file_storage()'), strpos($code, 'decideForAction('), 'the gate decides before the file is read');
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private function previousName(array $tokens, int $index): string
    {
        for ($i = $index - 1; $i >= 0; --$i) {
            if ($tokens[$i]->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STATIC])) {
                return ltrim($tokens[$i]->text, '\\');
            }
        }

        return '';
    }
}
