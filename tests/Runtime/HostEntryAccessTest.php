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

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The library's entry-point bases (the task bases, the privacy delegate, the
 * failed-message CLI, the host callback guard and the DI export bridge) hold
 * no access code and reach a container only through static methods of the
 * plugin's `Kernel`: `get()` of a host entry id, `decideForAction()` or an
 * entry method.
 *
 * @internal
 */
final class HostEntryAccessTest extends TestCase
{
    /** The library classes Moodle calls as a plugin's entry points. */
    private const array ENTRY_FILES = [
        'src/Bus/AbstractMessengerAdhocTask.php',
        'src/Bus/AbstractRecurringCommandTask.php',
        'src/Bus/FailedMessagesCli.php',
        'src/Bus/OneCommandCli.php',
        'src/Bus/RecurringCommandCli.php',
        'src/Logging/DebugLogCli.php',
        'src/Privacy/PrivacyProvider.php',
        'src/Runtime/HostCallback.php',
        'src/Support/DiBridgeSupport.php',
    ];

    #[Test]
    public function entryPointsHoldNoAccessCode(): void
    {
        foreach (self::ENTRY_FILES as $file) {
            $code = $this->code($file);

            self::assertDoesNotMatchRegularExpression('/\b(require_login|require_course_login|require_capability|has_capability|require_sesskey|confirm_sesskey)\s*\(/', $code, $file);
        }
    }

    #[Test]
    public function entryPointsCallOnlyThePluginKernel(): void
    {
        foreach (self::ENTRY_FILES as $file) {
            $code = $this->code($file);

            // No container is held or built: neither the kernel's container() nor a builder.
            self::assertDoesNotMatchRegularExpression('/::container\(\)|new\s+ContainerBuilder\b|new\s+\\\?[\w\\\]*Kernel\b/', $code, $file);

            // Every static call on a kernel class is an allowed entry.
            preg_match_all('/\$kernel(?:Class)?::(\w+)\(/', $code, $calls);

            foreach ($calls[1] as $method) {
                self::assertContains($method, ['get', 'decideForAction', 'errorLogger', 'component', 'init'], $file . ' calls ' . $method . '()');
            }
        }
    }

    private function code(string $file): string
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 2) . '/' . $file);

        // Comments may name what the code must not do.
        $tokens = array_filter(token_get_all($source), static fn (array|string $token): bool => !\is_array($token) || !\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true));

        return implode('', array_map(static fn (array|string $token): string => \is_array($token) ? $token[1] : $token, $tokens));
    }
}
