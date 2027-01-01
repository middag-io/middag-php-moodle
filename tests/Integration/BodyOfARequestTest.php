<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use Middag\Moodle\Tests\Integration\Fixture\FixturePageController;
use Middag\Moodle\Tests\Integration\Fixture\HttpAnswer;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\SiteBrowser;
use PHPUnit\Framework\Attributes\Test;

/**
 * What the page of a plugin answers to a body that it cannot read. A refused
 * one changes nothing.
 *
 * @internal
 */
final class BodyOfARequestTest extends MoodleSiteTestCase
{
    private const string ENTRY = '/local/fixtureone/index.php';

    protected function tearDown(): void
    {
        unset_config(FixturePageController::COUNTER_KEY, 'local_fixtureone');

        parent::tearDown();
    }

    #[Test]
    public function theStatusSaysWhyABodyIsRefused(): void
    {
        $browser = $this->browserAs([]);
        $bodies = [
            'XML' => ['application/xml', '<order/>', 415],
            'broken JSON' => ['application/json', '{"a":', 400],
            'JSON' => ['application/json', '{"a":1}', 200],
            'a form' => ['application/x-www-form-urlencoded', 'a=1', 200],
        ];

        foreach ($bodies as $kind => [$type, $body, $status]) {
            $before = FixturePageController::counter('local_fixtureone');
            $answer = $this->send($browser, $type, $body);

            self::assertSame($status, $answer->status, $kind . ': ' . substr($answer->body, 0, 300));
            self::assertSame($before + ($status === 200 ? 1 : 0), FixturePageController::counter('local_fixtureone'), $kind);
        }
    }

    /**
     * PHP gives nothing of a form over its limit, the sesskey included, so
     * without the 413 the answer would be the one of a missing sesskey.
     */
    #[Test]
    public function aFormOverTheLimitOfPhpIsTooLargeAndJsonIsRead(): void
    {
        $browser = $this->browserAs([]);
        $limit = $browser->get(self::ENTRY . '/body/limit')->json()['bytes'] ?? 0;
        self::assertGreaterThan(0, $limit);
        self::assertLessThan(1024 * 1024, $limit, 'the site of the tests has a small limit, below the one of its web server');
        $size = $limit + 1;

        $form = $browser->send('POST', self::ENTRY . '/counter', 'a=' . str_repeat('x', $size), ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json']);
        self::assertSame(413, $form->status, substr($form->body, 0, 300));
        self::assertSame(0, FixturePageController::counter('local_fixtureone'));

        self::assertSame(200, $this->send($browser, 'application/json', '{"a":"' . str_repeat('x', $size) . '"}')->status);
        self::assertSame(1, FixturePageController::counter('local_fixtureone'));
    }

    private function send(SiteBrowser $browser, string $type, string $body): HttpAnswer
    {
        $sesskey = $browser->get(self::ENTRY . '/session/read')->json()['sesskey'] ?? '';

        return $browser->send('POST', self::ENTRY . '/counter', $body, ['Content-Type' => $type, 'Accept' => 'application/json', 'X-CSRF-Token' => $sesskey]);
    }
}
