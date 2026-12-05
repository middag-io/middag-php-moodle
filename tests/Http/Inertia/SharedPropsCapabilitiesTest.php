<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Inertia;

use Middag\Moodle\Http\Inertia\InertiaSharedProps;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * `auth.capabilities` comes only from the product: the keys of its capability
 * map whose Moodle capability the user holds. The library shares no default
 * capability, so a product that declares none shares an empty list.
 *
 * @internal
 */
#[CoversClass(InertiaSharedProps::class)]
final class SharedPropsCapabilitiesTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $saved = [];

    protected function setUp(): void
    {
        $this->saved = ['USER' => $GLOBALS['USER'] ?? null, 'PAGE' => $GLOBALS['PAGE'] ?? null];
        $GLOBALS['USER'] = (object) ['id' => 2];
        $GLOBALS['PAGE'] = new stdClass();
        $GLOBALS['__middag_test_capabilities_asked'] = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['USER'] = $this->saved['USER'];
        $GLOBALS['PAGE'] = $this->saved['PAGE'];

        unset(
            $GLOBALS['__middag_test_has_capability'],
            $GLOBALS['__middag_test_capabilities_asked'],
            $GLOBALS['__middag_test_undefined_capabilities'],
        );
    }

    #[Test]
    public function noDefaultCapabilitiesWithoutADeclaration(): void
    {
        // The user holds every capability; the product declared none.
        $GLOBALS['__middag_test_has_capability'] = true;

        $auth = $this->auth(new MoodleCapabilityMap());

        self::assertSame([], $auth['capabilities']);
        self::assertSame([], $GLOBALS['__middag_test_capabilities_asked'], 'no capability is checked');
    }

    #[Test]
    public function onlyTheDeclaredCapabilitiesAreShared(): void
    {
        $GLOBALS['__middag_test_has_capability'] = true;
        $GLOBALS['__middag_test_undefined_capabilities'] = ['local/producta:gone'];

        $auth = $this->auth(new MoodleCapabilityMap([
            'orders.manage' => 'local/producta:manageorders',
            'reports.view' => 'local/producta:viewreports',
            'legacy.thing' => 'local/producta:gone',
        ]));

        self::assertSame(['orders.manage', 'reports.view'], $auth['capabilities']);
        self::assertSame(['local/producta:manageorders', 'local/producta:viewreports'], $GLOBALS['__middag_test_capabilities_asked']);
        self::assertNotContains('local/producta:manage', $auth['capabilities']);

        // A declared capability the user does not hold is not shared.
        $GLOBALS['__middag_test_has_capability'] = false;
        self::assertSame([], $this->auth(new MoodleCapabilityMap(['orders.manage' => 'local/producta:manageorders']))['capabilities']);
    }

    /**
     * @return array<string, mixed>
     */
    private function auth(MoodleCapabilityMap $map): array
    {
        return (new InertiaSharedProps(new RequestStack(), $map))->props()['auth']();
    }
}
