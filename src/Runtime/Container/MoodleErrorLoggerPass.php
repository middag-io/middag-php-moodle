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

use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Logging\Contract\SecretRedactorInterface;
use Middag\Framework\Logging\LogTrace;
use Middag\Moodle\Logging\ErrorLogLogger;
use Middag\Moodle\Logging\MoodleLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Keeps `MoodleLogger` out of the error log line of a failed request.
 *
 * The framework builds the logger of Symfony's `ErrorListener` as
 * `FailSafeLogger(RedactingLogger(inner))`, where `inner` is the container's
 * PSR-3 logger. `MoodleLogger` calls `debugging()`, which echoes the message
 * and its trace into the page before the error response is sent, so when the
 * container's logger is `MoodleLogger` the pass swaps the inner logger for
 * {@see ErrorLogLogger}; any other logger the composition bound stays. The
 * redactor is the one the application binds, in either order of the
 * composition root. `Kernel::errorLogger()` returns this service.
 *
 * @internal registered by MoodleBootstrap::configure()
 */
final class MoodleErrorLoggerPass implements CompilerPassInterface
{
    public const int PRIORITY = 50;

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(HttpKernelFactory::ERROR_LOGGER_ID) || !$container->has(LoggerInterface::class)) {
            return;
        }

        // Kernel::errorLogger() reads it.
        $failSafe = $container->getDefinition(HttpKernelFactory::ERROR_LOGGER_ID)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        $redacting = $failSafe->getArgument(0);

        if (!$redacting instanceof Definition) {
            return;
        }

        // The framework chose it when its defaults were registered, which can be before the application binds its own.
        if ($container->has(SecretRedactorInterface::class)) {
            $redacting->replaceArgument(1, new Reference(SecretRedactorInterface::class));
        }

        $class = $container->findDefinition(LoggerInterface::class)->getClass();

        if ($class !== null && is_a($class, MoodleLogger::class, true)) {
            $redacting->replaceArgument(0, new Definition(ErrorLogLogger::class, [new Reference(LogTrace::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)]));
        }
    }
}
