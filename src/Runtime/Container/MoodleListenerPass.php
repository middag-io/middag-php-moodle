<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime\Container;

use Middag\Moodle\Http\EventListener\MoodlePreHandleListener;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Registers the adapter's one listener of `kernel.controller`.
 *
 * The pre-handle listener shares priority 40 with the framework's controller
 * lifecycle listener, which hands the request to the controller, and listeners
 * of one priority run in registration order. The pass registers the definition
 * when the container compiles, after the composition root and the framework's
 * HTTP kernel services, so the request is always handed before `preHandle()`
 * runs. It registers nothing without the framework's HTTP kernel.
 *
 * @internal registered by MoodleBootstrap::configure()
 */
final class MoodleListenerPass implements CompilerPassInterface
{
    public const string PRE_HANDLE_ID = 'middag.moodle.listener.pre_handle';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('http_kernel') || $container->hasDefinition(self::PRE_HANDLE_ID)) {
            return;
        }

        $container->register(self::PRE_HANDLE_ID, MoodlePreHandleListener::class)
            ->addTag('kernel.event_listener', [
                'event' => KernelEvents::CONTROLLER,
                'method' => '__invoke',
                'priority' => MoodlePreHandleListener::PRIORITY,
            ]);

        if ($container->hasDefinition(MoodleAuthenticator::class)) {
            // It only writes down that the gate has let the request in.
            $container->getDefinition(MoodleAuthenticator::class)->addTag('kernel.event_listener', [
                'event' => KernelEvents::CONTROLLER,
                'method' => 'markGranted',
                'priority' => MoodleAuthenticator::GRANTED_PRIORITY,
            ]);
        }
    }
}
