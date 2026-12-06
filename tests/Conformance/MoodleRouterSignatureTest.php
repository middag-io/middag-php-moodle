<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Conformance;

use Middag\Framework\Http\Routing\Conformance\RouterSignatureConformanceTestCase;
use Middag\Moodle\Http\Routing\MoodleRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The framework's router surface kit on the Moodle router: the common
 * `register()`, `generateUrl()` and `getRoutes()` signatures, an empty
 * `$methods` list meaning any method, the routing exceptions and a context that
 * is never null.
 *
 * @internal
 */
#[CoversClass(MoodleRouter::class)]
final class MoodleRouterSignatureTest extends RouterSignatureConformanceTestCase
{
    private mixed $savedCfg = null;

    protected function setUp(): void
    {
        $this->savedCfg = $GLOBALS['CFG'] ?? null;
        $GLOBALS['CFG'] = (object) ['wwwroot' => 'https://moodle.example'];
    }

    protected function tearDown(): void
    {
        $GLOBALS['CFG'] = $this->savedCfg;
    }

    protected function createRouter(): UrlGeneratorInterface
    {
        return new MoodleRouter('local_example');
    }
}
