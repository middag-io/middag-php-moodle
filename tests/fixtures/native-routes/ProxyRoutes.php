<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

/*
 * The proxy route classes of two fixture plugins, in the namespaces Moodle's
 * router discovers by convention (`<component>\route\...`). Their callables
 * stand for the route Moodle is dispatching.
 */

namespace local_plugina\route {
    final class ProxyRoute
    {
        public function proxy(): void {}
    }
}

namespace local_pluginb\route {
    final class ProxyRoute
    {
        public function proxy(): void {}
    }

    final class InvokableRoute
    {
        public function __invoke(): void {}
    }
}
