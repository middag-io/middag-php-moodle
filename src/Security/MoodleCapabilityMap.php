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
 * The plugin's table from a domain capability key to a Moodle capability.
 *
 * A domain requirement such as `orders.manage` has no Moodle meaning until the
 * plugin maps it to one of its own capabilities (`local_shop:manageorders`).
 * The consumer's composition registers one map before it calls
 * `MoodleBootstrap::configure()`; the library ships no entries, so a key that
 * nobody mapped is denied by the capability checker.
 *
 * The map is a bijection onto plugin capabilities, checked when it is built:
 * every capability is a Moodle capability name (`type/name:capability`), no
 * two keys share a capability, and a core capability (`moodle/...`) is refused,
 * because a domain key must not borrow a permission the plugin does not own.
 *
 * @api
 */
final readonly class MoodleCapabilityMap
{
    /** A Moodle capability name, such as `local/shop:manageorders`. */
    private const string CAPABILITY = '/^[a-z][a-z0-9_]*\/[a-z][a-z0-9_]*:[a-z0-9_]+$/D';

    /**
     * @param array<string, string> $capabilities domain key to Moodle capability name
     */
    public function __construct(
        private array $capabilities = [],
    ) {
        $keyOf = [];

        foreach ($capabilities as $key => $capability) {
            if ($key === '' || $capability === '') {
                throw new InvalidArgumentException('A capability map entry is a non-empty domain key mapped to a non-empty Moodle capability name.');
            }

            if (preg_match(self::CAPABILITY, $capability) !== 1) {
                throw new InvalidArgumentException(sprintf('The domain key "%s" maps to "%s", which is not a Moodle capability name (type/name:capability).', $key, $capability));
            }

            if (str_starts_with($capability, 'moodle/')) {
                throw new InvalidArgumentException(sprintf('The domain key "%s" maps to the core capability "%s"; a plugin maps its domain keys to its own capabilities.', $key, $capability));
            }

            if (isset($keyOf[$capability])) {
                throw new InvalidArgumentException(sprintf('The domain keys "%s" and "%s" both map to "%s"; each capability belongs to one domain key.', $keyOf[$capability], $key, $capability));
            }

            $keyOf[$capability] = $key;
        }
    }

    /** The Moodle capability of `$key`, or null when the plugin did not map it. */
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
