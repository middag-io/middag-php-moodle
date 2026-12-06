<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime;

use Closure;
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Moodle\Http\Contract\RouterInterface;
use Psr\Container\ContainerInterface;

/**
 * The container seam of one kernel.
 *
 * Each kernel holds its own instance: the builder is the composition root's
 * closure, which returns the compiled builder on a cold boot or the dumped
 * container on a warm one. The container is built once, the product's facade
 * base is bound to it after the build, and {@see reset()} discards it and
 * unbinds the facade slot while the builder stays. There is no static
 * container.
 *
 * @internal the product's kernel owns it
 */
final class ContainerFactory
{
    private ?ContainerInterface $container = null;

    /**
     * @param Closure(RouterInterface): ContainerInterface $builder
     * @param class-string<AbstractFacade>                 $facadeBase the product's facade base
     */
    public function __construct(
        private readonly Closure $builder,
        private readonly string $facadeBase,
    ) {}

    public function build(RouterInterface $router): ContainerInterface
    {
        if ($this->container instanceof ContainerInterface) {
            return $this->container;
        }

        $container = ($this->builder)($router);
        $facadeBase = $this->facadeBase;
        $facadeBase::setFacadeContainer($container);

        return $this->container = $container;
    }

    public function container(): ?ContainerInterface
    {
        return $this->container;
    }

    /**
     * Discard the container and unbind the facade slot; the builder stays.
     */
    public function reset(): void
    {
        $facadeBase = $this->facadeBase;
        $facadeBase::clearResolvedInstances();
        $facadeBase::setFacadeContainer(null);

        $this->container = null;
    }
}
