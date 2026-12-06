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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The native router bridge handles neither a bearer token nor CORS: on r.php
 * Moodle answers both before the route runs, and the plugin's own entry serves
 * clients that need them. Comments may name them; code may not.
 *
 * @internal
 */
#[CoversNothing]
final class NoCorsOrBearerHandlingInTheBridgeTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function theBridgeCodeNamesNoBearerAndNoCors(): void
    {
        $code = self::codeOnly((string) file_get_contents(dirname(__DIR__, 2) . '/src/Support/RouterBridgeSupport.php'));

        foreach (['Authorization', 'Bearer', 'Access-Control', 'OPTIONS', 'HTTP_AUTHORIZATION'] as $name) {
            self::assertStringNotContainsStringIgnoringCase($name, $code, 'the bridge code handles ' . $name);
        }
    }
}
