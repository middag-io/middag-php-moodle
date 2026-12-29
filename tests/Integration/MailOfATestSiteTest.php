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

use Closure;
use local_fixtureone\app\Kernel as FixtureOne;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Moodle\Mail\MoodleMailTransport;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommand;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommandHandler;
use Middag\Moodle\Tests\Integration\Fixture\MailSink;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The two settings with which a test site protects real people hold for the mail
 * of a plugin, sent in a page or by the queue.
 *
 * @internal
 */
#[CoversClass(MoodleMailTransport::class)]
#[Group('mail-sink')]
final class MailOfATestSiteTest extends MoodleSiteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        MailSink::clear();
    }

    /**
     * @param Closure(self): void $send
     */
    #[Test]
    #[DataProvider('ways')]
    public function aMessageGoesToTheAddressOfTheSite(Closure $send): void
    {
        $this->setSiteSetting('divertallemailsto', 'team@example.org');
        $send($this);

        $sent = MailSink::messages();
        self::assertCount(1, $sent);
        self::assertSame(['team@example.org'], $sent[0]['to']);
        self::assertStringContainsString('jane@example.org', $sent[0]['subject'], 'Moodle says who would receive it.');
    }

    /**
     * @param Closure(self): void $send
     */
    #[Test]
    #[DataProvider('ways')]
    public function anAddressOfTheExceptionsReceivesItsOwn(Closure $send): void
    {
        $this->setSiteSetting('divertallemailsto', 'team@example.org');
        $this->setSiteSetting('divertallemailsexcept', 'tester@example.org, jane@example.org');
        $send($this);

        self::assertSame([['jane@example.org']], array_column(MailSink::messages(), 'to'));
    }

    /**
     * @param Closure(self): void $send
     */
    #[Test]
    #[DataProvider('ways')]
    public function withTheMailOffNothingIsSent(Closure $send): void
    {
        $this->setSiteSetting('noemailever', '1');
        $send($this);

        self::assertSame([], MailSink::messages());
    }

    /**
     * @return iterable<string, array{Closure(self): void}>
     */
    public static function ways(): iterable
    {
        yield 'by the mailer' => [static function (self $test): void {
            $mailer = FixtureOne::get(MailerInterface::class);
            self::assertInstanceOf(MailerInterface::class, $mailer);
            $mailer->send(FixtureCommandHandler::email());
        }];

        yield 'by the queue' => [static function (self $test): void {
            $user = $test->userWith([]);
            $marker = 'mail' . bin2hex(random_bytes(4));
            $bus = FixtureOne::get(MessageBusInterface::class);
            self::assertInstanceOf(MessageBusInterface::class, $bus);
            $bus->dispatch(new FixtureCommand($marker), [new UserContextStamp((int) $user->id)]);
            MailSink::clear();

            $cron = self::runCron();
            self::assertCount(1, FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
            unset_config('run_' . $marker, 'local_fixtureone');
        }];
    }
}
