<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Privacy;

use IteratorAggregate;
use Traversable;

/**
 * The product's privacy providers: the value of `tagged_iterator('privacy.provider')`.
 *
 * Registered by `MoodleBootstrap::configure()` as `middag.privacy_providers`
 * and tagged `middag.host_entry`, so the delegate reads it through the
 * product's kernel. The container hands it the lazy iterator, keyed by service
 * id and ordered by tag priority; nothing scans the container at run time.
 *
 * @internal
 *
 * @implements IteratorAggregate<string, object>
 */
final readonly class PrivacyProviders implements IteratorAggregate
{
    /**
     * @param iterable<string, object> $providers
     */
    public function __construct(private iterable $providers) {}

    public function getIterator(): Traversable
    {
        yield from $this->providers;
    }
}
