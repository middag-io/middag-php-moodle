<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Opens a page that the site served in a real Chrome, does something in it and
 * gives what it says. The runner of the CI has Chrome; `CHROME_BIN` names another.
 */
final class Chrome
{
    /**
     * @param string $script the body of an async function: `require` is the one of Moodle, and what it returns is the answer
     */
    public static function run(string $html, string $script): mixed
    {
        $ending = <<<HTML
            <script>
            window.addEventListener('load', async () => {
                const wait = (ms) => new Promise((done) => setTimeout(done, ms));
                const say = document.createElement('pre');
                say.id = 'said';
                try {
                    say.textContent = btoa(unescape(encodeURIComponent(JSON.stringify(await (async () => { {$script} })()))));
                } catch (error) {
                    say.textContent = btoa('"' + String(error).replace(/[^ -!#-\\[\\]-~]/g, ' ') + '"');
                }
                document.body.append(say);
            });
            </script></body>
            HTML;
        // The page is a file here, so what it asks the site for fails, and Moodle
        // would open a dialog about it that takes the focus. Nothing is asked.
        $html = preg_replace('/<head[^>]*>/', '$0<script>XMLHttpRequest.prototype.send = () => {};</script>', $html, 1);
        $file = tempnam(sys_get_temp_dir(), 'it-page-') . '.html';
        file_put_contents($file, str_contains($html, '</body>') ? str_replace('</body>', $ending, $html) : $html . $ending);

        try {
            $chrome = new Process([getenv('CHROME_BIN') ?: 'google-chrome', '--headless=new', '--no-sandbox', '--disable-gpu', '--allow-file-access-from-files', '--virtual-time-budget=20000', '--dump-dom', 'file://' . $file], timeout: 90);
            $chrome->mustRun();
        } finally {
            unlink($file);
        }

        if (preg_match('#<pre id="said">([^<]*)</pre>#', $chrome->getOutput(), $said) !== 1) {
            throw new RuntimeException('The page never answered: ' . substr($chrome->getErrorOutput(), -800));
        }

        return json_decode((string) base64_decode($said[1], true), true, 512, JSON_THROW_ON_ERROR);
    }
}
