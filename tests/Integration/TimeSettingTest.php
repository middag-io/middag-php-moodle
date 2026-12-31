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

use admin_setting;
use admin_settingpage;
use Middag\Moodle\Settings\Page;
use Middag\Moodle\Settings\SettingsNamingPolicy;
use Middag\Moodle\Settings\SettingsResolver;
use Middag\Moodle\Settings\Type\Time;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * An hour and its minutes, saved by Moodle and read by their own keys.
 *
 * @internal
 */
final class TimeSettingTest extends MoodleSiteTestCase
{
    private const string PLUGIN = 'local_fixtureone';

    private const string HOUR = 'fixtureone_core_opens';

    private const string MINUTES = 'fixtureone_core_opens_minutes';

    protected function setUp(): void
    {
        global $CFG;

        parent::setUp();

        require_once $CFG->libdir . '/adminlib.php';
        $this->forget();
    }

    protected function tearDown(): void
    {
        $this->forget();

        parent::tearDown();
    }

    #[Test]
    public function theHourAndTheMinutesAreReadByTheirKeys(): void
    {
        self::assertSame('', $this->setting()->write_setting(['h' => '14', 'm' => '35']));

        self::assertSame([self::HOUR => '14', self::MINUTES => '35'], $this->rows());
        self::assertSame('35', get_config(self::PLUGIN, self::MINUTES));
        self::assertEquals(['h' => '14', 'm' => '35'], $this->setting()->get_setting());
    }

    #[Test]
    public function aNewSiteReceivesTheDefault(): void
    {
        $this->update();

        self::assertSame([self::HOUR => '9', self::MINUTES => '0'], $this->rows());
    }

    /** What the update of a site does with the settings: it builds them, and writes the default of each one that has no value. */
    private function update(): void
    {
        admin_apply_default_settings($this->page(), false);
    }

    private function setting(): admin_setting
    {
        return array_values((array) $this->page()->settings)[0];
    }

    private function page(): admin_settingpage
    {
        [$page] = (new SettingsResolver(new SettingsNamingPolicy('fixtureone_')))->resolveExtensionPages(
            'core',
            [new Page('general', settings: [new Time('opens', ['h' => 9, 'm' => 0], 'setting_greeting', 'setting_greeting_desc')])],
            self::PLUGIN,
        );

        return $page;
    }

    /**
     * @return array<string, string>
     */
    private function rows(): array
    {
        global $DB;

        return $DB->get_records_select_menu('config_plugins', 'plugin = ? AND ' . $DB->sql_like('name', '?'), [self::PLUGIN, '%opens%'], 'name', 'name, value');
    }

    private function forget(): void
    {
        foreach (array_keys($this->rows()) as $name) {
            unset_config($name, self::PLUGIN);
        }
    }
}
