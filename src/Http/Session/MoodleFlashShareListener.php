<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Session;

use core\notification;
use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Framework\Http\Session\FlashShareListener;
use Middag\Framework\Http\Session\HostSessionStorage;
use Middag\Ui\Shared\ValueObject\FlashMessages;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Flash\AutoExpireFlashBag;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * One queue for the Moodle developer: Moodle's `\core\notification` messages
 * join the `flash` prop, after the product's `FlashBag` messages of the same
 * level.
 *
 * The framework's {@see FlashShareListener} (`kernel.request`, 120) shares the
 * `flash` prop from the `FlashBag`, and reads the bag to do so. This listener
 * runs after it, at {@see self::PRIORITY}, and shares the `flash` prop as a
 * closure. With a `FlashBag` it puts the messages read back in the bag, so
 * both queues are read and cleared only when the prop is resolved, and a
 * response that does not resolve it (a redirect, a JSON error, a partial
 * reload that excludes `flash`) leaves them for the next page. An
 * `AutoExpireFlashBag` gives its messages to this request alone: putting them
 * back would queue them for the next request, so the closure carries the
 * messages read instead. Nothing runs when the host session is not open.
 *
 * Moodle's notification types map to the four levels (`success`, `error`,
 * `info`, `warning`); any other type is `info`. The message text is passed
 * unchanged, as data: the client renders it as text.
 *
 * @internal
 */
final readonly class MoodleFlashShareListener
{
    public const int PRIORITY = 12;

    private const array LEVELS = ['success', 'error', 'info', 'warning'];

    public function __construct(
        private HostSessionStorage $host,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->host->hostSessionActive()) {
            return;
        }

        $bag = $this->flashBag($event->getRequest());
        $shared = InertiaManager::getShared()['flash'] ?? null;

        $read = [];

        if ($bag instanceof FlashBagInterface && $shared instanceof FlashMessages) {
            foreach (self::LEVELS as $level) {
                foreach ($shared->{$level} as $message) {
                    if ($bag instanceof AutoExpireFlashBag) {
                        $read[$level][] = $message;
                    } else {
                        $bag->add($level, $message);
                    }
                }
            }
        }

        InertiaManager::share('flash', fn (): FlashMessages => $this->resolve($bag, $read));
    }

    /**
     * The `flash` prop: the bag's messages first, then Moodle's queue, each in
     * queue order. Both are cleared here, and only here.
     *
     * @param array<string, list<string>> $read the messages of an `AutoExpireFlashBag` already read this request
     */
    private function resolve(?FlashBagInterface $bag, array $read): FlashMessages
    {
        if (!$this->host->hostSessionActive()) {
            return FlashMessages::fromArray([]);
        }

        $levels = $read;

        foreach ($bag instanceof FlashBagInterface ? $bag->all() : [] as $level => $messages) {
            foreach ($messages as $message) {
                $levels[$level][] = $message;
            }
        }

        foreach (notification::fetch() as $message) {
            $levels[$this->level((string) $message->get_message_type())][] = $message->get_message();
        }

        return FlashMessages::fromArray($levels);
    }

    private function level(string $type): string
    {
        return \in_array($type, self::LEVELS, true) ? $type : 'info';
    }

    private function flashBag(Request $request): ?FlashBagInterface
    {
        if (!$request->hasPreviousSession()) {
            return null;
        }

        $session = $request->getSession();

        return $session instanceof FlashBagAwareSessionInterface ? $session->getFlashBag() : null;
    }
}
