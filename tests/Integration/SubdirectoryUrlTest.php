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

use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\RequestOrigin;
use Middag\Moodle\Http\Routing\MoodleRouter;
use Middag\Moodle\Http\Routing\MoodleUrlResolver;
use moodle_url;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The URLs of a site in a subdirectory, with Moodle's real `moodle_url`: it
 * puts `wwwroot` in front of a path and takes it off a local URL, which the
 * unit suite's stand-in does not reproduce.
 *
 * @internal
 */
final class SubdirectoryUrlTest extends TestCase
{
    private const string EXPECTED = '/moodle/local/fixtureone/index.php/orders/7?tab=a%20b&page=2';

    private string $wwwroot;

    protected function setUp(): void
    {
        global $CFG;

        $this->wwwroot = $CFG->wwwroot;
        $CFG->wwwroot = 'https://moodle.example/moodle';
    }

    protected function tearDown(): void
    {
        global $CFG;

        $CFG->wwwroot = $this->wwwroot;
    }

    #[Test]
    public function theResolvedUrlCarriesTheSubdirectoryOnce(): void
    {
        self::assertSame(self::EXPECTED, (new MoodleUrlResolver($this->router()))->url('orders', self::parameters()));
    }

    #[Test]
    public function anAbsoluteAnswerOfTheRouterKeepsTheSubdirectory(): void
    {
        $router = $this->createStub(RouterInterface::class);
        $router->method('generateUrl')->willReturn($this->router()->generateUrl('orders', self::parameters(), UrlGeneratorInterface::ABSOLUTE_URL));

        self::assertSame(self::EXPECTED, (new MoodleUrlResolver($router))->url('orders'));
    }

    #[Test]
    public function aMoodleUrlBuiltFromTheResolvedPathDoesNotRepeatTheSubdirectory(): void
    {
        $url = (new MoodleUrlResolver($this->router()))->url('orders', self::parameters());

        self::assertSame('https://moodle.example' . self::EXPECTED, (new moodle_url(RequestOrigin::withoutSitePath($url)))->out(false));
    }

    private function router(): MoodleRouter
    {
        $router = new MoodleRouter('local_fixtureone');
        $router->register('orders', '/orders/{id}', 'Shop\OrderController', 'show');

        return $router;
    }

    /**
     * @return array<string, int|string>
     */
    private static function parameters(): array
    {
        return ['id' => 7, 'tab' => 'a b', 'page' => 2];
    }
}
