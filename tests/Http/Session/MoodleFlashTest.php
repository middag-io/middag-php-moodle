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

use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Session\HostSession;
use Middag\Moodle\Http\Session\MoodleFlashShareListener;
use Middag\Moodle\Http\Session\MoodleSessionStorage;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Http\Session\Fixture\SessionEntryTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Session\Flash\AutoExpireFlashBag;

/**
 * The flash is the Symfony `FlashBag`: `add()` appends, and the `flash` prop is
 * a list per level with the four level keys. The bootstrap's flash bag option
 * also takes Symfony's `AutoExpireFlashBag`.
 *
 * @internal
 */
#[CoversClass(MoodleFlashShareListener::class)]
#[CoversClass(MoodleBootstrap::class)]
#[RunTestsInSeparateProcesses]
final class MoodleFlashTest extends SessionEntryTestCase
{
    #[Test]
    public function addAccumulatesAsAListPerLevel(): void
    {
        $this->serveMain('/flash');

        self::assertSame(['success' => ['one', 'two']], $_SESSION['_middag_local_producta_flashes']);

        $body = json_decode((string) $this->serveMain('/page')->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame(['success' => ['one', 'two']], $body['flash']);
    }

    #[Test]
    public function autoExpireFlashBagExpiresAfterOneRequest(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
        (new MoodleBootstrap('local_producta', 'local_producta_failed', AutoExpireFlashBag::class))->configure($builder);

        self::assertSame(AutoExpireFlashBag::class, $builder->getDefinition(HttpKernelFactory::SESSION_FLASH_BAG_ID)->getClass());

        // Request one adds a message and does not read it.
        $this->requestSession()->getFlashBag()->add('info', 'only for the next page');

        // Request two may show it; it is there whether read or not.
        self::assertSame(['info' => ['only for the next page']], $this->requestSession()->getFlashBag()->peekAll());

        // Request three no longer has it.
        self::assertSame([], $this->requestSession()->getFlashBag()->peekAll());
    }

    /** The product's session as a new request builds it over the same `$_SESSION`. */
    private function requestSession(): HostSession
    {
        $session = new HostSession(
            self::storage(),
            null,
            new AutoExpireFlashBag(MoodleSessionStorage::bagKey('local_producta', 'flashes')),
        );
        $session->start();

        return $session;
    }
}
