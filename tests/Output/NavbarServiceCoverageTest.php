<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Output;

use Middag\Moodle\Output\NavbarService;
use Middag\Moodle\Support\VersionSupport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Test NavbarService.
 *
 * Builds the navbar dropdown context and renders it through the global
 * $OUTPUT. Capability gating (has_capability) and the Bootstrap 4/5 split
 * (VersionSupport → $CFG->branch) are stubbed in tests/bootstrap.php; the
 * version cache is reset per case so the branch can vary.
 *
 * @internal
 */
#[CoversClass(NavbarService::class)]
final class NavbarServiceCoverageTest extends TestCase
{
    private const string TEMPLATE = 'navbar-usernavigation';

    private object $output;

    private mixed $prevOutput;

    private mixed $prevCfg;

    protected function setUp(): void
    {
        $this->output = new class {
            /** @var array<int, array{0: string, 1: array}> */
            public array $rendered = [];

            public function render_from_template(string $name, array $context): string
            {
                $this->rendered[] = [$name, $context];

                return 'NAV:' . $name;
            }
        };

        $this->prevOutput = $GLOBALS['OUTPUT'] ?? null;
        $this->prevCfg = $GLOBALS['CFG'] ?? null;
        $GLOBALS['OUTPUT'] = $this->output;
        $GLOBALS['__middag_test_has_capability'] = true;

        $this->setMoodleBranch(500);
    }

    protected function tearDown(): void
    {
        $GLOBALS['OUTPUT'] = $this->prevOutput;
        $GLOBALS['CFG'] = $this->prevCfg;
        unset($GLOBALS['__middag_test_has_capability'], $GLOBALS['__middag_test_last_capability']);
        (new ReflectionProperty(VersionSupport::class, 'bootstrapped'))->setValue(null, false);
    }

    #[Test]
    public function returnsEmptyWhenUserLacksTheDefaultCapability(): void
    {
        $GLOBALS['__middag_test_has_capability'] = false;

        $this->assertSame('', NavbarService::render('local_example', $this->items()));
        $this->assertSame([], $this->output->rendered);
    }

    #[Test]
    public function returnsEmptyWhenTheConsumerPassesNoItems(): void
    {
        $this->assertSame('', NavbarService::render('local_example', []));
        $this->assertSame([], $this->output->rendered);
    }

    #[Test]
    public function returnsEmptyWhenNoItemIsValid(): void
    {
        $this->assertSame('', NavbarService::render('local_example', [['name' => 'No url'], ['url' => '/no-name']]));
        $this->assertSame([], $this->output->rendered);
    }

    #[Test]
    public function rendersOnlyTheConsumerItemsInOrder(): void
    {
        NavbarService::render('local_example', $this->items());

        $this->assertSame(
            [
                ['url' => '/home', 'name' => 'Home', 'icon' => 'home'],
                ['separator' => true],
                ['url' => '/tools', 'name' => 'Tools', 'badge' => '3', 'badge_color' => 'danger'],
            ],
            $this->lastContext()['actionitems'],
        );
        $this->assertSame(3, $this->lastContext()['hasitems']);
    }

    #[Test]
    public function dropsInvalidItemsAndKeepsSeparators(): void
    {
        NavbarService::render('local_example', [
            ['name' => 'No url'],
            ['separator' => true],
            ['url' => '/ok', 'name' => 'Ok'],
            ['url' => '/no-name'],
        ]);

        $this->assertSame([['separator' => true], ['url' => '/ok', 'name' => 'Ok']], $this->lastContext()['actionitems']);
    }

    #[Test]
    public function passesItemUrlsThroughUnfiltered(): void
    {
        // URLs are the consumer's responsibility: render() does not filter them.
        NavbarService::render('local_example', [['url' => 'javascript:alert(1)', 'name' => 'Trusted by consumer']]);

        $this->assertSame(
            [['url' => 'javascript:alert(1)', 'name' => 'Trusted by consumer']],
            $this->lastContext()['actionitems'],
        );
    }

    #[Test]
    public function rendersDropdownForModernMoodle(): void
    {
        $this->setMoodleBranch(500);

        $result = NavbarService::render('local_example', $this->items());

        $this->assertSame('NAV:local_example/' . self::TEMPLATE, $result);
        $context = $this->lastContext();
        $this->assertSame('data-bs-toggle="dropdown"', $context['dropdown_toggle_attr']);
        $this->assertSame('dropdown-menu-end', $context['dropdown_menu_align']);
    }

    #[Test]
    public function rendersLegacyAttributesForOldMoodle(): void
    {
        $this->setMoodleBranch(404);

        NavbarService::render('local_example', $this->items());

        $context = $this->lastContext();
        $this->assertSame('data-toggle="dropdown"', $context['dropdown_toggle_attr']);
        $this->assertSame('dropdown-menu-right', $context['dropdown_menu_align']);
    }

    #[Test]
    public function mergesTheConsumerTemplateContext(): void
    {
        $badge = ['text' => '3', 'color' => 'warning'];

        NavbarService::render('local_example', $this->items(), ['badge' => $badge]);

        $this->assertSame($badge, $this->lastContext()['badge']);
    }

    #[Test]
    public function libraryKeysTakePrecedenceOverTheConsumerTemplateContext(): void
    {
        NavbarService::render('local_example', $this->items(), ['hasitems' => 0, 'menu_id' => 'overridden', 'extra' => 'kept']);

        $context = $this->lastContext();
        $this->assertSame(3, $context['hasitems']);
        $this->assertSame('navbar-action-menu', $context['menu_id']);
        $this->assertSame('kept', $context['extra']);
    }

    #[Test]
    public function checksSiteConfigByDefault(): void
    {
        NavbarService::render('local_example', $this->items());

        $this->assertSame('moodle/site:config', $GLOBALS['__middag_test_last_capability']);
    }

    #[Test]
    public function checksTheCapabilityTheConsumerNames(): void
    {
        $result = NavbarService::render('local_example', $this->items(), capability: 'local/example:viewmenu');

        $this->assertSame('local/example:viewmenu', $GLOBALS['__middag_test_last_capability']);
        $this->assertSame('NAV:local_example/' . self::TEMPLATE, $result);
    }

    #[Test]
    public function returnsEmptyWhenUserLacksTheConsumerCapability(): void
    {
        $GLOBALS['__middag_test_has_capability'] = false;

        $this->assertSame('', NavbarService::render('local_example', $this->items(), capability: 'local/example:viewmenu'));
        $this->assertSame([], $this->output->rendered);
    }

    #[Test]
    public function usesNeutralDefaultsForTheLabelAndTheIds(): void
    {
        NavbarService::render('local_example', $this->items());

        $context = $this->lastContext();
        $this->assertSame('Menu', $context['aria_label_user']);
        $this->assertSame('navbar-action-menu-toggle', $context['toggle_id']);
        $this->assertSame('navbar-action-menu', $context['menu_id']);
        $this->assertArrayNotHasKey('health_badge', $context);
    }

    #[Test]
    public function passesTheConsumerLabelAndIdsToTheTemplate(): void
    {
        NavbarService::render('local_example', $this->items(), ariaLabel: 'Example menu', toggleId: 'example-toggle', menuId: 'example-menu');

        $context = $this->lastContext();
        $this->assertSame('Example menu', $context['aria_label_user']);
        $this->assertSame('example-toggle', $context['toggle_id']);
        $this->assertSame('example-menu', $context['menu_id']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function items(): array
    {
        return [
            ['url' => '/home', 'name' => 'Home', 'icon' => 'home'],
            ['separator' => true],
            ['url' => '/tools', 'name' => 'Tools', 'badge' => '3', 'badge_color' => 'danger'],
        ];
    }

    private function setMoodleBranch(int $branch): void
    {
        $GLOBALS['CFG'] = (object) ['branch' => $branch, 'release' => '', 'version' => 2025000000];
        (new ReflectionProperty(VersionSupport::class, 'bootstrapped'))->setValue(null, false);
    }

    /**
     * @return array<string, mixed> the template context passed to $OUTPUT
     */
    private function lastContext(): array
    {
        return $this->output->rendered[0][1];
    }
}
