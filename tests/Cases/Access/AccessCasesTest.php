<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Access;

use Middag\Framework\Tests\Cases\CaseSet;
use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Tests\Cases\Host\Browser;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use PHPUnit\Framework\Attributes\Test;

/** @internal */
final class AccessCasesTest extends MoodleTestCase
{
    private ?AccessAdapter $access = null;

    protected function tearDown(): void
    {
        $this->access?->remove();
        parent::tearDown();
    }

    /** By the pages: who is not in goes to the sign-in of Moodle, and comes back to the page that was asked, and never to another site. */
    #[Test]
    public function aPersonComesBackToThePageThatWasAsked(): void
    {
        $this->adapter(CaseSet::named('access')->suite, [], AccessAdapter::NEW_BROWSER);
        $page = '/local/cases/index.php/api/profile';

        $browser = new Browser();
        $answer = $browser->send('GET', $page, ['Accept' => 'text/html']);
        self::assertSame([303, Browser::ORIGIN . '/login/index.php'], [$answer['status'], $answer['headers']['location'][0] ?? null]);
        self::assertSame(Browser::ORIGIN . $page, $browser->signIn('sub-ana', AccessAdapter::PASSWORD));
        self::assertSame(200, $browser->send('GET', $page)['status']);

        foreach (["/{$page}", "/.{$page}", '/local/cases/index.php//other.example/x'] as $odd) {
            $browser = new Browser();
            $browser->send('GET', $odd, ['Accept' => 'text/html']);
            self::assertStringStartsWith(Browser::ORIGIN . '/', (string) $browser->signIn('sub-ana', AccessAdapter::PASSWORD), $odd);
        }
    }

    protected static function set(): string
    {
        return 'access';
    }

    protected static function paths(): array
    {
        return [AccessAdapter::NEW_BROWSER, AccessAdapter::OLD_BROWSER];
    }

    protected static function elsewhere(): array
    {
        // The page of the sign-in, the cookie that it gives and the way out are of Moodle.
        return ['s02' => [], 's03' => [], 's04' => []];
    }

    protected static function known(): array
    {
        return [
            's01' => new Known(Outcome::NotHere, 'The session is of Moodle. It ends after a time with nobody using it, which the site says, and it has no total time.', [4 => ['status', 'ran']]),
        ];
    }

    protected function adapter(array $suite, array $case, string $path): AccessAdapter
    {
        return $this->access = new AccessAdapter($suite, $this->project->directory, $path);
    }
}
