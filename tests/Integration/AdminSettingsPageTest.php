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

use admin_settingpage;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * The fixture's settings.php declares its page with the typed settings
 * classes (MDL-011): Moodle's admin tree holds the resolved page with the keys
 * under the product's prefix, the page renders on the served site and a save
 * through Moodle's own form writes the prefixed key of the plugin.
 *
 * @internal
 */
#[CoversNothing]
final class AdminSettingsPageTest extends MoodleSiteTestCase
{
    private const string SECTION = 'fixtureone_core_general';

    private const string KEY = 'fixtureone_core_greeting';

    protected function tearDown(): void
    {
        set_config(self::KEY, 'hello', 'local_fixtureone');

        parent::tearDown();
    }

    #[Test]
    public function theAdminTreeHoldsTheResolvedPageWithPrefixedKeys(): void
    {
        global $CFG;

        require_once $CFG->libdir . '/adminlib.php';

        $page = admin_get_root(true, true)->locate(self::SECTION);

        self::assertInstanceOf(admin_settingpage::class, $page);
        self::assertSame('Fixture one settings', (string) $page->visiblename);
        self::assertSame(
            ['local_fixtureone/fixtureone_core_greeting', 'local_fixtureone/fixtureone_core_enabled'],
            array_values(array_map(static fn ($setting): string => $setting->plugin . '/' . $setting->name, (array) $page->settings)),
        );
    }

    #[Test]
    public function aSaveThroughMoodlesFormWritesThePrefixedKey(): void
    {
        global $DB;

        $browser = $this->browserAs(['moodle/site:config']);
        $form = $browser->get('/admin/settings.php?section=' . self::SECTION);

        self::assertSame(200, $form->status, substr($form->body, 0, 400));
        self::assertStringContainsString('name="s_local_fixtureone_' . self::KEY . '"', $form->body);
        self::assertSame(1, preg_match('/name="sesskey" value="([^"]+)"/', $form->body, $match));

        $saved = $browser->post('/admin/settings.php', [
            'section' => self::SECTION,
            'action' => 'save-settings',
            'sesskey' => $match[1],
            'return' => '',
            's_local_fixtureone_' . self::KEY => 'saved by the form',
            's_local_fixtureone_fixtureone_core_enabled' => '1',
        ]);

        self::assertContains($saved->status, [200, 303], substr($saved->body, 0, 400));
        self::assertSame('saved by the form', $DB->get_field('config_plugins', 'value', ['plugin' => 'local_fixtureone', 'name' => self::KEY]));
    }
}
