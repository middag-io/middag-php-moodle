<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Mail;

use Middag\Moodle\Mail\MoodleMailTransport;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Mime\Email;

/**
 * Base of the mail transport tests: a Moodle site with a data and a temp
 * directory (and a code directory beside them) on disk, and the recording
 * `email_to_user()` stub reset for each test.
 *
 * @internal
 */
abstract class MailTransportTestCase extends TestCase
{
    protected string $root;

    protected string $dataroot;

    protected string $tempdir;

    protected string $dirroot;

    private mixed $previousConfig = null;

    protected function setUp(): void
    {
        global $CFG;

        $this->previousConfig = $CFG ?? null;
        $this->root = sys_get_temp_dir() . '/middag-mail-' . bin2hex(random_bytes(6));
        $this->dataroot = $this->root . '/moodledata';
        $this->tempdir = $this->dataroot . '/temp';
        $this->dirroot = $this->root . '/moodle';

        foreach ([$this->tempdir, $this->dirroot, $this->dataroot . '/exports'] as $directory) {
            mkdir($directory, 0o777, true);
        }

        $CFG = new stdClass();
        $CFG->dataroot = $this->dataroot;
        $CFG->tempdir = $this->tempdir;
        $CFG->localrequestdir = $this->root . '/localrequestdir';
        $CFG->dirroot = $this->dirroot;
        $GLOBALS['__middag_test_emails'] = [];
        unset($GLOBALS['__middag_test_email_result']);
    }

    protected function tearDown(): void
    {
        global $CFG;

        $CFG = $this->previousConfig;
        unset($GLOBALS['__middag_test_emails'], $GLOBALS['__middag_test_email_result']);
        self::remove($this->root);
    }

    protected function transport(): MoodleMailTransport
    {
        return new MoodleMailTransport();
    }

    protected function email(string $to = 'jane@example.org'): Email
    {
        return (new Email())->from('sender@example.org')->to($to)->subject('Hello')->text('Plain text');
    }

    /**
     * A file with content under `$directory`; its path.
     */
    protected function file(string $directory, string $name = 'report.pdf'): string
    {
        $path = $directory . '/' . $name;
        file_put_contents($path, 'content');

        return $path;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function sent(): array
    {
        return $GLOBALS['__middag_test_emails'];
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }

        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::remove($path . '/' . $entry);
            }
        }

        rmdir($path);
    }
}
