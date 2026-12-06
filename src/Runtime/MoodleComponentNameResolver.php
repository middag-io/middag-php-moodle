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

use Middag\Framework\Kernel\Contract\ComponentNameResolverInterface;

/**
 * Answers the component of the product whose container holds it.
 *
 * @experimental
 */
final readonly class MoodleComponentNameResolver implements ComponentNameResolverInterface
{
    public function __construct(
        private string $component,
    ) {}

    public function nativeComponent(): string
    {
        return $this->component;
    }
}
