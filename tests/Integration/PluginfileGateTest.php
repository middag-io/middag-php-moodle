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

use context_system;
use Middag\Moodle\Domain\File\FileService;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\SiteBrowser;
use PHPUnit\Framework\Attributes\Test;

/**
 * The plugin's file-serving callback asks the plugin's gate before it
 * serves a file of its file area: a refused request serves nothing, an
 * allowed one serves the stored file, through Moodle's own pluginfile.php.
 *
 * @internal
 */
final class PluginfileGateTest extends MoodleSiteTestCase
{
    private const string CONTENT = 'fixture file content';

    private int $fileId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $file = get_file_storage()->create_file_from_string([
            'contextid' => context_system::instance()->id,
            'component' => 'local_fixtureone',
            'filearea' => 'docs',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'note-' . bin2hex(random_bytes(4)) . '.txt',
        ], self::CONTENT);
        $this->fileId = (int) $file->get_id();
    }

    protected function tearDown(): void
    {
        get_file_storage()->get_file_by_id($this->fileId)?->delete();
        parent::tearDown();
    }

    #[Test]
    public function aRequestWithoutALoginServesNothing(): void
    {
        $answer = SiteBrowser::forSite()->get($this->url());

        self::assertStringNotContainsString(self::CONTENT, $answer->body);
        self::assertNotSame(200, $answer->status);
    }

    #[Test]
    public function aRefusedRequestServesNothing(): void
    {
        $answer = $this->browserAs([])->get($this->url());

        self::assertStringNotContainsString(self::CONTENT, $answer->body);
        self::assertNotSame(200, $answer->status);
    }

    #[Test]
    public function anAllowedRequestServesTheFile(): void
    {
        $answer = $this->browserAs(['local/fixtureone:view'])->get($this->url());

        self::assertSame(200, $answer->status, $answer->body);
        self::assertSame(self::CONTENT, $answer->body);
    }

    /**
     * What a person sent is not shown in the address of the site, unless who
     * programs asks for it.
     */
    #[Test]
    public function theAddressOfAFileDownloadsItUnlessToldOtherwise(): void
    {
        $file = get_file_storage()->get_file_by_id($this->fileId);
        self::assertNotFalse($file);
        $browser = $this->browserAs(['local/fixtureone:view']);
        $service = new FileService();
        $path = static fn (string $url): string => parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);

        self::assertStringStartsWith('attachment', (string) $browser->get($path($service->getUrl($file)))->header('Content-Disposition'));
        self::assertStringStartsWith('inline', (string) $browser->get($path($service->getUrl($file, false)))->header('Content-Disposition'));
    }

    private function url(): string
    {
        $file = get_file_storage()->get_file_by_id($this->fileId);
        self::assertNotFalse($file);

        return '/pluginfile.php/' . context_system::instance()->id . '/local_fixtureone/docs/0/' . rawurlencode($file->get_filename());
    }
}
