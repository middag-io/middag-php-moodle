<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Security;

use InvalidArgumentException;

/**
 * The product's table from a domain capability key to a Moodle capability.
 *
 * A domain requirement such as `orders.manage` has no Moodle meaning until the
 * product maps it to one of its own capabilities (`local_shop:manageorders`).
 * The consumer's composition registers one map before it calls
 * `MoodleBootstrap::configure()`; the library ships no entries, so a key that
 * nobody mapped is denied by the capability checker.
 *
 * @api
 */
final readonly class MoodleCapabilityMap
{
    /**
     * @param array<string, string> $capabilities domain key to Moodle capability name
     */
    public function __construct(
        private array $capabilities = [],
    ) {
        foreach ($capabilities as $key => $capability) {
            if ($key === '' || $capability === '') {
                throw new InvalidArgumentException('A capability map entry is a non-empty domain key mapped to a non-empty Moodle capability name.');
            }
        }
    }

    /** The Moodle capability of `$key`, or null when the product did not map it. */
    public function capabilityFor(string $key): ?string
    {
        return $this->capabilities[$key] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        return $this->capabilities;
    }
}
