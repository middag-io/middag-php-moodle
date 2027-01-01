<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use Middag\Framework\Bus\Context\Impersonation;
use Middag\Framework\Bus\Contract\UserContextResolverInterface;

/**
 * The user context that a plugin binds.
 *
 * @internal
 */
final class PluginUserContext implements UserContextResolverInterface
{
    public static int|string|null $userId = null;

    public function getCurrentUserId(): int|string|null
    {
        return self::$userId;
    }

    public function getImpersonation(): ?Impersonation
    {
        return null;
    }
}
