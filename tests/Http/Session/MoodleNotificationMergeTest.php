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

use Closure;
use core\notification;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Inertia\InertiaFactory;
use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Moodle\Http\Inertia\MoodleInertiaBootstrap;
use Middag\Moodle\Http\Session\MoodleFlashShareListener;
use Middag\Moodle\Tests\Http\Session\Fixture\SessionEntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Ui\Shared\ValueObject\FlashMessages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Flash\AutoExpireFlashBag;

/**
 * Moodle's `\core\notification` queue joins the `flash` prop: each message
 * under its level, after the plugin's `FlashBag` messages; both queues are
 * drained only when the prop is resolved, and only while the Moodle session
 * is open. The text is data.
 *
 * @internal
 */
#[CoversClass(MoodleFlashShareListener::class)]
#[RunTestsInSeparateProcesses]
final class MoodleNotificationMergeTest extends SessionEntryTestCase
{
    private const string FLASHES = '_middag_local_plugina_flashes';

    #[Test]
    public function moodleNotificationsJoinTheFlashPropAfterTheFlashBag(): void
    {
        $_SESSION[self::FLASHES] = ['success' => ['bag-saved'], 'error' => ['bag-failed']];
        notification::add('moodle-saved', notification::SUCCESS);
        notification::add('moodle-odd', 'unknown-type');
        notification::add('moodle-failed', notification::ERROR);
        notification::add('moodle-note', notification::INFO);
        notification::add('moodle-careful', notification::WARNING);

        $flash = $this->page();

        self::assertSame([
            'success' => ['bag-saved', 'moodle-saved'],
            'error' => ['bag-failed', 'moodle-failed'],
            'info' => ['moodle-odd', 'moodle-note'],
            'warning' => ['moodle-careful'],
        ], $flash);

        // Both queues were drained by the resolution.
        self::assertSame([], $_SESSION[self::FLASHES]);
        self::assertObjectNotHasProperty('notifications', $GLOBALS['SESSION']);
    }

    #[Test]
    public function aResponseThatDoesNotResolveFlashLeavesTheQueues(): void
    {
        $_SESSION[self::FLASHES] = ['success' => ['bag-saved']];
        notification::add('moodle-saved', notification::SUCCESS);

        // A redirect, a JSON error and a page that leaves `flash` out.
        foreach (['/redirect', '/error', '/plain'] as $path) {
            $this->serveMain($path);

            self::assertSame(['success' => ['bag-saved']], $_SESSION[self::FLASHES], $path);
            self::assertCount(1, $GLOBALS['SESSION']->notifications, $path);
        }

        self::assertSame(['success' => ['bag-saved', 'moodle-saved']], $this->page());
    }

    #[Test]
    public function anAutoExpireFlashBagShowsItsMessagesOnTheNextPageOnce(): void
    {
        self::installSessionPlugin(PluginAKernel::class, 'local_plugina', static function (ContainerBuilder $builder): void {
            $builder->getDefinition(HttpKernelFactory::SESSION_FLASH_BAG_ID)->setClass(AutoExpireFlashBag::class);
        });
        notification::add('moodle-saved', notification::SUCCESS);

        $this->serveMain('/flash');

        self::assertSame(['success' => ['one', 'two', 'moodle-saved']], $this->page());
        self::assertSame([], $this->page());
        self::assertSame(['display' => [], 'new' => []], $_SESSION[self::FLASHES]);
    }

    #[Test]
    public function noMergeWithoutAnActiveSession(): void
    {
        notification::add('moodle-saved', notification::SUCCESS);
        $GLOBALS['__middag_test_session_active'] = false;

        self::assertSame([], $this->page());
        self::assertNotInstanceOf(Closure::class, InertiaManager::getShared()['flash'] ?? null);
        self::assertCount(1, $GLOBALS['SESSION']->notifications);

        // Open when the request starts, closed by the time the prop is resolved.
        $GLOBALS['__middag_test_session_active'] = true;
        $this->serveMain('/plain');
        $flash = InertiaManager::getShared()['flash'] ?? null;
        self::assertInstanceOf(Closure::class, $flash);

        $GLOBALS['__middag_test_session_active'] = false;
        $resolved = $flash();

        self::assertInstanceOf(FlashMessages::class, $resolved);
        self::assertEquals(new stdClass(), $resolved->jsonSerialize());
        self::assertCount(1, $GLOBALS['SESSION']->notifications);
    }

    #[Test]
    public function theMessageIsPassedAsData(): void
    {
        $text = '<b>Saved</b></script><script>alert(1)</script> & "done"';
        notification::add($text, notification::INFO);

        $this->serveMain('/plain');
        $flash = InertiaManager::getShared()['flash'] ?? null;
        self::assertInstanceOf(Closure::class, $flash);

        // The first page load embeds the props in Moodle's mount markup.
        InertiaFactory::setHtmlBootstrap(static fn (array $page, string $json, string $attr): Response => new Response(MoodleInertiaBootstrap::mountMarkup('app', '', $json, 'local_example')));
        $html = (string) InertiaFactory::render('Page', [], Request::create('/'))->toResponse()->getContent();

        self::assertSame(1, substr_count($html, '</script>'), 'the message cannot close the JSON block');
        self::assertStringNotContainsString('<b>', $html);

        $start = (int) strpos($html, '>', (int) strpos($html, 'data-page')) + 1;
        $json = substr($html, $start, (int) strrpos($html, '</script>') - $start);
        $page = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame([$text], $page['props']['flash']['info'], 'the text reaches the prop unchanged');
    }

    /**
     * Serve the page that resolves the `flash` prop and return it.
     *
     * @return array<string, list<string>>
     */
    private function page(): array
    {
        $response = $this->serveMain('/page');
        $body = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return (array) $body['flash'];
    }
}
