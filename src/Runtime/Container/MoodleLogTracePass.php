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

use Middag\Framework\Bus\Contract\UserContextResolverInterface;
use Middag\Framework\Bus\NullUserContextResolver;
use Middag\Framework\Http\Auth\ActingUser;
use Middag\Framework\Kernel\Container\LateService;
use Middag\Framework\Logging\LogTrace;
use Middag\Moodle\Bus\MoodleUserContext;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Asks the plugin's user context who acted, when the plugin binds one: through
 * the framework's {@see ActingUser}, which asks the message in hand first, since
 * a scheduled task of Moodle has no person. It is decided here because the
 * plugin's services may come after `MoodleBootstrap::configure()`.
 *
 * With no context, or with the framework's default, which knows nobody, the
 * framework carries no user in a message, and Moodle's own keeps answering.
 *
 * @internal registered by MoodleBootstrap::configure()
 */
final class MoodleLogTracePass implements CompilerPassInterface
{
    private const int USER_CONTEXT = 3;

    public function process(ContainerBuilder $container): void
    {
        $id = UserContextResolverInterface::class;

        if (!$container->hasDefinition(LogTrace::class) || !$container->has($id) || $container->findDefinition($id)->getClass() === NullUserContextResolver::class) {
            return;
        }

        $trace = $container->getDefinition(LogTrace::class);
        $asked = $trace->getArguments()[self::USER_CONTEXT] ?? null;

        if ($asked instanceof Definition && $asked->getClass() === MoodleUserContext::class) {
            // Asked at the first line, since the plugin's context can itself need the
            // logger, and by a weak reference, so who keeps a logger keeps no container.
            $trace->setArgument(self::USER_CONTEXT, LateService::argument($container, 'middag.log.acting_user', new Reference($container->has(ActingUser::class) ? ActingUser::class : $id)));
        }
    }
}
