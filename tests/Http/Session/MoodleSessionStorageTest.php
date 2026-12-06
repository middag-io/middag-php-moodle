<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Session;

use core\session\manager;
use Middag\Framework\Http\Session\HostSession;
use Middag\Framework\Http\Session\HostSessionInactiveException;
use Middag\Framework\Http\Session\HostSessionOwnedException;
use Middag\Framework\Http\Session\HostSessionStorage;
use Middag\Moodle\Http\Session\MoodleHostSessionState;
use Middag\Moodle\Http\Session\MoodleSessionStorage;
use Middag\Moodle\Tests\Http\Session\Fixture\MoodleSessionGlobals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SessionHandlerInterface;
use stdClass;
use Symfony\Component\HttpFoundation\Session\Attribute\AttributeBag;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;
use Symfony\Component\HttpFoundation\Session\Storage\PhpBridgeSessionStorage;
use Throwable;

/**
 * The storage is a guest in the session Moodle opened: it fails loud when
 * Moodle closed it, never changes the id, never saves and never reaches the
 * save handler, and keeps the product's bags under keys of the product.
 *
 * @internal
 */
#[CoversClass(MoodleSessionStorage::class)]
#[CoversClass(MoodleHostSessionState::class)]
final class MoodleSessionStorageTest extends TestCase
{
    use MoodleSessionGlobals;

    protected function setUp(): void
    {
        $this->openMoodleSession();
    }

    protected function tearDown(): void
    {
        $this->restoreMoodleSession();
    }

    #[Test]
    public function itExtendsTheBridgeAndImplementsTheHostContract(): void
    {
        $reflection = new ReflectionClass(MoodleSessionStorage::class);
        $storage = self::storage();

        self::assertTrue($reflection->isFinal());
        self::assertSame(PhpBridgeSessionStorage::class, $reflection->getParentClass() instanceof ReflectionClass ? $reflection->getParentClass()->getName() : null);
        self::assertInstanceOf(HostSessionStorage::class, $storage);
        self::assertStringContainsString('@api', (string) $reflection->getDocComment());
        self::assertFalse($storage->supportsRegenerate());
        self::assertFalse($storage->supportsSave());
    }

    #[Test]
    public function startFailsLoudAfterWriteClose(): void
    {
        $storage = self::storage();
        $session = new HostSession($storage, new AttributeBag(MoodleSessionStorage::bagKey('local_producta', 'attributes')));

        // While Moodle's session is open, a write reaches $_SESSION.
        $session->set('step', 'one');
        self::assertSame('one', $_SESSION['_middag_local_producta_attributes']['step']);

        manager::write_close();

        foreach ([static fn (): bool => self::storage()->start(), static fn (): mixed => self::storage()->getBag('attributes'), static fn (): mixed => $session->set('step', 'lost')] as $call) {
            try {
                $call();
                self::fail('A closed Moodle session must refuse the call.');
            } catch (HostSessionInactiveException) {
                $this->addToAssertionCount(1);
            }
        }

        self::assertSame('one', $_SESSION['_middag_local_producta_attributes']['step']);
    }

    #[Test]
    public function theSessionIdIsNeverChanged(): void
    {
        $storage = self::storage();
        $session = new HostSession($storage);
        $session->set('kept', 'value');

        $calls = [
            'regenerate' => static fn (): mixed => $storage->regenerate(true),
            'invalidate' => static fn (): mixed => $session->invalidate(),
            'migrate' => static fn (): mixed => $session->migrate(true),
            'setId' => static fn (): mixed => $storage->setId('attacker-chosen'),
            'setName' => static fn (): mixed => $storage->setName('OTHER'),
        ];

        foreach ($calls as $name => $call) {
            try {
                $call();
                self::fail($name . '() must throw: Moodle owns the session id.');
            } catch (HostSessionOwnedException) {
                self::assertSame('moodle-sid', $storage->getId(), $name);
                self::assertSame('value', $session->get('kept'), $name . ' cleared nothing before the throw');
            }
        }

        // setId() and setName() throw in every state, also with the session closed.
        manager::write_close();

        foreach (['setId', 'setName'] as $name) {
            try {
                $storage->{$name}('x');
                self::fail($name . '() must throw with the session closed too.');
            } catch (HostSessionOwnedException) {
                self::assertSame('moodle-sid', $storage->getId());
            }
        }
    }

    #[Test]
    public function getIdFollowsMoodleRegeneration(): void
    {
        $storage = self::storage();
        self::assertSame('moodle-sid', $storage->getId());

        $user = new stdClass();
        $user->id = 9;
        manager::login_user($user);

        self::assertSame('regenerated-9', $storage->getId());
    }

    #[Test]
    public function constructionKeepsMoodlesSaveHandler(): void
    {
        $handler = (string) ini_get('session.save_handler');

        foreach ([true, false, null] as $state) {
            if ($state === null) {
                unset($GLOBALS['__middag_test_session_active']);
            } else {
                $GLOBALS['__middag_test_session_active'] = $state;
            }

            $storage = self::storage();

            self::assertSame($handler, (string) ini_get('session.save_handler'));
            self::assertNotInstanceOf(SessionHandlerInterface::class, $storage->getSaveHandler(), 'the storage holds no handler of its own');
        }
    }

    #[Test]
    public function saveIsEmptyAndMoodleWrites(): void
    {
        $storage = self::storage();
        $session = new HostSession($storage, new AttributeBag(MoodleSessionStorage::bagKey('local_producta', 'attributes')));
        $session->set('name', 'value');

        $session->save();

        // Nothing closed: the session is still started and still writable, and
        // the value already sits in $_SESSION for Moodle's own close to write.
        self::assertTrue($storage->isStarted());
        self::assertSame('value', $_SESSION['_middag_local_producta_attributes']['name']);
        $session->set('after', 'save');
        self::assertSame('save', $_SESSION['_middag_local_producta_attributes']['after']);
    }

    #[Test]
    public function bagsDoNotTouchMoodleKeys(): void
    {
        $moodleSession = $_SESSION['SESSION'];
        $moodleUser = $_SESSION['USER'];
        $before = [serialize($moodleSession), serialize($moodleUser)];

        $session = $this->productSession('local_producta');
        $session->set('name', 'value');
        $session->getFlashBag()->add('success', 'saved');
        $session->get('name');
        $session->getFlashBag()->all();

        self::assertSame($moodleSession, $_SESSION['SESSION']);
        self::assertSame($moodleUser, $_SESSION['USER']);
        self::assertSame($before, [serialize($_SESSION['SESSION']), serialize($_SESSION['USER'])]);
    }

    #[Test]
    public function bagKeysCarryTheComponentName(): void
    {
        $session = $this->productSession('local_producta');
        $session->set('name', 'value');
        $session->getFlashBag()->add('info', 'hello');

        $keys = array_keys($_SESSION);
        sort($keys);

        self::assertSame(['SESSION', 'USER', '_middag_local_producta_attributes', '_middag_local_producta_flashes', '_middag_local_producta_meta'], $keys);
        self::assertSame('_middag_local_shop_flashes', MoodleSessionStorage::bagKey('local_shop', 'flashes'));
    }

    #[Test]
    public function aStorageThatFailsLeavesTheSessionAsItWas(): void
    {
        $GLOBALS['__middag_test_session_active'] = false;
        $before = $_SESSION;

        try {
            $this->productSession('local_producta')->set('name', 'value');
            self::fail('A closed session refuses the write.');
        } catch (Throwable $throwable) {
            self::assertInstanceOf(HostSessionInactiveException::class, $throwable);
        }

        self::assertSame($before, $_SESSION);
    }

    private function productSession(string $component): HostSession
    {
        return new HostSession(
            self::storage($component),
            new AttributeBag(MoodleSessionStorage::bagKey($component, 'attributes')),
            new FlashBag(MoodleSessionStorage::bagKey($component, 'flashes')),
        );
    }
}
