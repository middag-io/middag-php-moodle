<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Security;

use core\files\curl_security_helper;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The product's outbound HTTP client, as the composition binds it, refuses
 * internal destinations in a real Moodle: the decision is Moodle's own
 * curl_security_helper with the site's blocked hosts, not a stub.
 *
 * @internal
 */
#[CoversNothing]
final class OutboundRequestRefusalTest extends MoodleSiteTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function internalDestinations(): iterable
    {
        yield 'loopback' => ['http://127.0.0.1/'];

        yield 'cloud metadata' => ['http://169.254.169.254/latest/meta-data/'];
    }
}
