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

use Middag\Framework\Kernel\ServiceDiscovery;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Keeps the names of the classes that production left out, by `#[When]` or
 * `#[WhenNot]`, for the kernel to write one line in the log of the boot that
 * compiled.
 *
 * @internal registered by MoodleBootstrap::configure()
 */
final class MoodleLeftOutPass implements CompilerPassInterface
{
    /** Before Symfony's first passes (100), which drop the marks. */
    public const int PRIORITY = 200;

    public const string PARAMETER = 'middag.moodle.left_out';

    public function process(ContainerBuilder $container): void
    {
        $container->setParameter(self::PARAMETER, ServiceDiscovery::leftOut($container));
    }
}
