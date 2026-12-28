<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Bus\MessageBusFactory;
use Middag\Moodle\Bus\AdhocUserId;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Bus\MoodleUserContext;
use Middag\Moodle\Exception\LoginAsDispatchException;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\TransportTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Transport\Sender\SendersLocator;

/**
 * End to end on the sending side, in a web request: the framework's bus with
 * its user-context middleware, `MoodleUserContext` as the resolver and the
 * adhoc transport as the sender. The acting user is stamped on what is
 * queued; under login-as the dispatch throws and nothing is queued; an
 * explicit null stamp is system work and is queued with no user.
 *
 * @internal
 */
#[CoversClass(MoodleUserContext::class)]
#[CoversClass(MoodleAdhocTransport::class)]
final class MoodleUserContextDispatchTest extends TransportTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['USER']);
        parent::tearDown();
    }

    #[Test]
    public function theActingUserIsStampedOnWhatIsQueued(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 5];

        $this->bus()->dispatch(new QueuedCommand('as 5'));

        self::assertSame([5], $this->queuedUsers());
    }

    #[Test]
    public function underLoginAsTheWorkIsQueuedWithBothNamesAndItsLimit(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 5, 'realuser' => 2, 'loginascontext' => (object) ['id' => 9]];

        $this->bus()->dispatch(new QueuedCommand('as 5, by 2'));

        self::assertSame([5], $this->queuedUsers());
    }

    #[Test]
    public function underLoginAsTheDispatchIsRefusedAndNothingIsQueued(): void
    {
        // A login-as whose limit cannot be read.
        $GLOBALS['USER'] = (object) ['id' => 5, 'realuser' => 2];

        try {
            $this->bus()->dispatch(new QueuedCommand('as 5, by 2'));
            self::fail('A dispatch to a transport under login-as must be refused.');
        } catch (LoginAsDispatchException $loginAsDispatchException) {
            // The sending middleware asked the resolver, before any sender ran.
            self::assertStringStartsWith('The limit of this login-as cannot be read', $loginAsDispatchException->getMessage());
            self::assertSame(0, $this->adhoc->queued, 'nothing is sent');
        }
    }

    #[Test]
    public function underLoginAsAnExplicitUserStampIsRefusedByTheTransport(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 5, 'realuser' => 2];

        try {
            $this->bus()->dispatch(new QueuedCommand('as 5, by 2'), [new UserContextStamp(5)]);
            self::fail('An explicit user stamp under login-as must be refused.');
        } catch (LoginAsDispatchException) {
            self::assertSame(0, $this->adhoc->queued, 'nothing is sent');
        }
    }

    #[Test]
    public function underLoginAsSystemWorkWithANullStampIsQueuedWithNoUser(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 5, 'realuser' => 2];

        $this->bus()->dispatch(new QueuedCommand('system'), [new UserContextStamp(null)]);

        self::assertSame([null], $this->queuedUsers());
    }

    private function bus(): MessageBus
    {
        $transport = $this->transport();

        return (new MessageBusFactory())->create(
            new HandlersLocator([]),
            new SendersLocator([QueuedCommand::class => ['async']], new ServiceLocator(['async' => static fn (): MoodleAdhocTransport => $transport])),
            null,
            [],
            new MoodleUserContext(),
        );
    }

    /**
     * @return list<?int>
     */
    private function queuedUsers(): array
    {
        $serializer = new CommandSerializer();
        $users = [];

        foreach (LiveAdhocQueue::$rows as $task) {
            $data = json_decode((string) $task->get_custom_data_as_string(), true);
            self::assertIsArray($data);
            $users[] = AdhocUserId::ofEnvelope($serializer->decode(['body' => $data['body'], 'headers' => $data['headers']]));
        }

        return $users;
    }
}
