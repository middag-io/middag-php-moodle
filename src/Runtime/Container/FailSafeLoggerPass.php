<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime\Container;

use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Logging\FailSafeLogger;
use Middag\Moodle\Logging\MoodleLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Alias;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * A logger that the plugin binds can fail, as when its place is full or gone,
 * and that failure must not reach who writes, so a {@see FailSafeLogger} goes
 * around it. The one of this library does not fail.
 *
 * The plugin may give the logger when the container is ready, with
 * `$container->set(LoggerInterface::class, ...)`. So a definition keeps its id, and
 * {@see FailSafeLoggerReferencesPass} points to the protected one who asked for it. An alias
 * is changed here, where who asks for its target still asks for the target.
 *
 * @internal registered by MoodleBootstrap::configure()
 */
final class FailSafeLoggerPass implements CompilerPassInterface
{
    /** After the passes of a plugin (0), which can bind or decorate the logger, and before {@see HostVisibilityPass}, which reads the tag. */
    public const int PRIORITY = HostVisibilityPass::PRIORITY + 1;

    public const string ID = 'middag.moodle.fail_safe_logger';

    /** Around the decorators of the plugin. */
    private const int OUTERMOST = -1024;

    public function process(ContainerBuilder $container): void
    {
        if (!$container->has(LoggerInterface::class)) {
            return;
        }

        $logger = $container->findDefinition(LoggerInterface::class);
        $class = $logger->getClass();

        if ($class !== null && (is_a($class, MoodleLogger::class, true) || is_a($class, FailSafeLogger::class, true))) {
            return;
        }

        $failSafe = $container->register(self::ID, FailSafeLogger::class);

        if ($container->hasAlias(LoggerInterface::class) && $logger->isSynthetic()) {
            // Symfony decorates no synthetic service.
            $alias = $container->getAlias(LoggerInterface::class);
            $failSafe->setArguments([new Reference((string) $alias)]);
            $container->setAlias(LoggerInterface::class, new Alias(self::ID, $alias->isPublic()));

            return;
        }

        if ($container->hasAlias(LoggerInterface::class) || self::isDecorated($container)) {
            $failSafe->setDecoratedService(LoggerInterface::class, null, self::OUTERMOST)
                ->setArguments([new Reference(self::ID . '.inner')]);

            return;
        }

        // `Kernel::get()` reads it.
        $failSafe->setArguments([new Reference(LoggerInterface::class)])->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
    }

    private static function isDecorated(ContainerBuilder $container): bool
    {
        foreach ($container->getDefinitions() as $definition) {
            if (($definition->getDecoratedService()[0] ?? null) === LoggerInterface::class) {
                return true;
            }
        }

        return false;
    }
}
