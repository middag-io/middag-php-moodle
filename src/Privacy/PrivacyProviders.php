<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Privacy;

use IteratorAggregate;
use Symfony\Contracts\Service\ServiceProviderInterface;
use Traversable;

/**
 * The plugin's privacy providers: the services tagged `privacy.provider`.
 *
 * Registered by `MoodleBootstrap::configure()` as `middag.privacy_providers`
 * and tagged `middag.host_entry`, so the delegate reads it through the
 * plugin's kernel. The container hands it a locator, keyed by service id and
 * ordered by tag priority, which builds each provider when it is asked: one
 * that cannot be built does not hide the others. Nothing scans the container
 * at run time.
 *
 * @internal
 *
 * @implements IteratorAggregate<string, mixed>
 */
final readonly class PrivacyProviders implements IteratorAggregate
{
    /**
     * @param ServiceProviderInterface<mixed> $providers
     */
    public function __construct(private ServiceProviderInterface $providers) {}

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->providers->getProvidedServices());
    }

    public function get(string $id): mixed
    {
        return $this->providers->get($id);
    }

    public function getIterator(): Traversable
    {
        foreach ($this->ids() as $id) {
            yield $id => $this->get($id);
        }
    }
}
