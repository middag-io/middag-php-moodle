<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Client\Fixture;

/**
 * A {@see FakeCurlSecurityHelper} that also reports the addresses it resolved,
 * in `CURLOPT_RESOLVE` form, as Moodle's `get_resolve_info()` does.
 *
 * @internal
 */
final class ResolvingCurlSecurityHelper extends FakeCurlSecurityHelper
{
    /**
     * @param list<string> $resolveInfo
     * @param list<string> $blockedHosts
     */
    public function __construct(public array $resolveInfo = [], array $blockedHosts = [])
    {
        parent::__construct($blockedHosts);
    }

    /**
     * @return list<string>
     */
    public function get_resolve_info(): array
    {
        return $this->resolveInfo;
    }
}
