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

use Middag\Framework\Logging\FailSafeLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Alias;
use Symfony\Component\DependencyInjection\Compiler\AbstractRecursivePass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The second half of {@see FailSafeLoggerPass}, after autowiring: who asks for
 * the logger of the plugin receives the protected one.
 *
 * @internal registered by MoodleBootstrap::configure()
 */
final class FailSafeLoggerReferencesPass extends AbstractRecursivePass
{
    protected bool $skipScalars = true;

    public function process(ContainerBuilder $container): void
    {
        // With an alias or a decorator, Symfony has already done it.
        if (!$container->hasDefinition(FailSafeLoggerPass::ID) || !$container->hasDefinition(LoggerInterface::class)) {
            return;
        }

        foreach ($container->getAliases() as $id => $alias) {
            if ((string) $alias === LoggerInterface::class) {
                $container->setAlias($id, new Alias(FailSafeLoggerPass::ID, $alias->isPublic()));
            }
        }

        parent::process($container);
    }

    protected function processValue(mixed $value, bool $isRoot = false): mixed
    {
        // It protects by itself, and what is inside it may need to see the failure.
        if ($value instanceof Definition && $value->getClass() === FailSafeLogger::class) {
            return $value;
        }

        if ($value instanceof Reference && (string) $value === LoggerInterface::class) {
            return new Reference(FailSafeLoggerPass::ID, $value->getInvalidBehavior());
        }

        return parent::processValue($value, $isRoot);
    }
}
