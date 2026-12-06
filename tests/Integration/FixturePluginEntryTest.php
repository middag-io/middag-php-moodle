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
use Middag\Moodle\Runtime\MoodleLibraryVersionCheck;
use Middag\Moodle\Support\RouterBridgeSupport;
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
    private const array ENTRIES = ['index.php', 'api.php', 'lib.php', 'classes/route/api/proxy.php', 'classes/task/queue_task.php'];

    #[Test]
    public function entriesCallOnlyTheProductKernel(): void
    {
        foreach (['local_fixtureone', 'local_fixturetwo'] as $component) {
            foreach (self::ENTRIES as $entry) {
                $file = __DIR__ . '/../Integration/fixtures/' . $component . '/' . $entry;
                $tokens = PhpToken::tokenize((string) file_get_contents($file));

                $imports = $this->imports($tokens);

                foreach ($tokens as $index => $token) {
                    // No object of the library is built in an entry, and no static
                    // call goes to a library class other than the bridge's.
                    // The one exception: the status check the plugin hands
                    // Moodle's Check API, which boots nothing (MDL-026).
                    if ($token->is(T_NEW)) {
                        $built = $this->nextName($tokens, $index);
                        self::assertSame(MoodleLibraryVersionCheck::class, $imports[$built] ?? $built, sprintf('%s/%s builds an object', $component, $entry));
                    }

                    if (!$token->is(T_DOUBLE_COLON) || ($tokens[$index + 1] ?? null)?->is(T_CLASS)) {
                        continue;
                    }

                    // A call, resolved through the file's imports: only the
                    // product's own Kernel, never the library's base Kernel.
                    $name = $this->previousName($tokens, $index);
                    $class = $imports[$name] ?? $name;
                    self::assertContains(
                        $class,
                        [$component . '\app\Kernel', $component . '\app\HomeController', RouterBridgeSupport::class, AccessOutcome::class, HostCallback::class],
                        sprintf('%s/%s calls %s statically', $component, $entry, $class),
                    );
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
     *
     * @return array<string, string> short name => imported class
     */
    private function imports(array $tokens): array
    {
        $imports = [];

        foreach ($tokens as $index => $token) {
            if ($token->is(T_USE) && ($tokens[$index + 2] ?? null)?->is([T_NAME_QUALIFIED, T_STRING])) {
                $class = ltrim($tokens[$index + 2]->text, '\\');
                $imports[substr((string) strrchr('\\' . $class, '\\'), 1)] = $class;
            }
        }

        return $imports;
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private function nextName(array $tokens, int $index): string
    {
        for ($i = $index + 1, $count = count($tokens); $i < $count; ++$i) {
            if ($tokens[$i]->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                return ltrim($tokens[$i]->text, '\\');
            }
        }

        return '';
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
