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

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tags the ids that Moodle code outside the container reads by class.
 *
 * It only tags: the framework's `HostVisibilityPass` is the one place that
 * makes a service public. It runs at priority 50, before the module passes
 * (0), so `CommandSerializer::class` is a host entry under its own id and the
 * messenger task bases never read it through an alias.
 *
 * @internal registered by MoodleBootstrap::configure()
 */
final class MoodleHostEntryPass implements CompilerPassInterface
{
    public const int PRIORITY = 50;

    public function process(ContainerBuilder $container): void
    {
        // The access gate and its reader: Kernel::decideForAction() reads them
        // for a callback outside the kernel.
        foreach ([CommandSerializer::class, HttpKernelFactory::ACCESS_GATE_ID, HttpKernelFactory::ACCESS_READER_ID] as $id) {
            if (!$container->hasDefinition($id)) {
                continue;
            }

            $definition = $container->getDefinition($id);

            if (!$definition->hasTag(HostVisibilityPass::HOST_ENTRY_TAG)) {
                $definition->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
            }
        }
    }
}
