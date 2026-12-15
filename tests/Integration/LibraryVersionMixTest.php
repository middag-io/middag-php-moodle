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

use Middag\Moodle\Runtime\PluginVendorDirectory;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * The library version check of each fixture (`<component>_status_checks()`)
 * in Moodle's status report on the served site: only a user with
 * `report/status:view` sees it; with one set of versions both rows are OK;
 * a second Composer set that ships another framework version, registered by
 * the first plugin's lib.php, raises the check on the second plugin's row.
 *
 * @internal
 */
#[CoversNothing]
final class LibraryVersionMixTest extends MoodleSiteTestCase
{
    private const string REPORT = '/report/status/index.php';

    private string $mix = '';

    protected function tearDown(): void
    {
        global $CFG;

        @unlink($CFG->dataroot . '/local_fixtureone.mix');

        if ($this->mix !== '') {
            remove_dir($this->mix);
        }

        parent::tearDown();
    }

    #[Test]
    public function aNonAdministratorNeverSeesTheNotice(): void
    {
        $this->addMix();
        $page = $this->browserAs([])->get(self::REPORT);

        self::assertStringNotContainsString('Library versions of', $page->body);
        self::assertStringNotContainsString('v1.0.0', $page->body);
    }

    #[Test]
    public function aMatchRaisesNothing(): void
    {
        $page = $this->report();

        foreach (['local_fixtureone', 'local_fixturetwo'] as $component) {
            self::assertStringContainsString('Library versions of ' . $component, $page);
            self::assertStringContainsString($component . ': every plugin on the site ships the same library versions.', $page);
        }
    }

    #[Test]
    public function aMixRaisesTheCheckOnTheOtherPluginsRequest(): void
    {
        $this->addMix();
        $page = $this->report();

        self::assertStringContainsString('local_fixturetwo: plugins on the site ship different library versions.', $page);
        self::assertStringNotContainsString('local_fixturetwo: every plugin on the site ships the same library versions.', $page);

        // The mix gone, the next report shows the match again.
        $this->tearDownMix();
        self::assertStringContainsString('local_fixturetwo: every plugin on the site ships the same library versions.', $this->report());
    }

    private function report(): string
    {
        $page = $this->browserAs(['report/status:view'])->get(self::REPORT);
        self::assertSame(200, $page->status, substr($page->body, 0, 400));

        return $page->body;
    }

    /**
     * A second registered Composer set, a copy of the site's with another
     * middag-io/framework version, named by the file the first fixture reads.
     */
    private function addMix(): void
    {
        global $CFG;

        // The plugin's own vendor/ (ZIP) or the root one (Composer at the Moodle root).
        $real = (string) realpath(PluginVendorDirectory::of($CFG->dirroot . '/local/fixtureone'));
        $this->mix = $CFG->dataroot . '/it-mix-' . bin2hex(random_bytes(4));
        mkdir($this->mix . '/composer', 0o777, true);

        $installed = require $real . '/composer/installed.php';
        self::assertIsArray($installed['versions']['middag-io/framework'] ?? null);
        $installed['versions']['middag-io/framework'] = ['pretty_version' => 'v1.0.0', 'version' => '1.0.0.0', 'reference' => null, 'type' => 'library', 'install_path' => $real . '/middag-io/framework', 'aliases' => [], 'dev_requirement' => false];
        file_put_contents($this->mix . '/composer/installed.php', '<?php return ' . var_export($installed, true) . ';');
        file_put_contents($this->mix . '/autoload.php', '<?php (new \Composer\Autoload\ClassLoader(__DIR__))->register();');
        file_put_contents($CFG->dataroot . '/local_fixtureone.mix', $this->mix . '/autoload.php');
    }

    private function tearDownMix(): void
    {
        global $CFG;

        unlink($CFG->dataroot . '/local_fixtureone.mix');
    }
}
