<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use core\task\manager as task_manager;
use Middag\Framework\Bus\Conformance\UserContextResolverConformanceTestCase;
use Middag\Framework\Bus\Contract\UserContextResolverInterface;
use Middag\Moodle\Bus\MoodleUserContext;

/**
 * The framework's user context kit over {@see MoodleUserContext}. A user acts
 * through `$USER`, as a login or Moodle's cron sets it; each subclass names one
 * kind of system work, during which `$USER` keeps the last user, as the cron
 * user stays set up for every task cron runs.
 *
 * @internal
 */
abstract class MoodleUserContextConformanceCase extends UserContextResolverConformanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['CFG'] = (object) [];
        task_manager::$runningtask = null;
    }

    protected function tearDown(): void
    {
        task_manager::$runningtask = null;
        unset($GLOBALS['USER'], $GLOBALS['CFG']);
    }

    protected function createResolver(): UserContextResolverInterface
    {
        return new MoodleUserContext();
    }

    protected function actAsAnonymous(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 0];
    }

    protected function actAsUser(int|string $id): void
    {
        $GLOBALS['USER'] = (object) ['id' => (int) $id];
    }

    protected function supportsImpersonation(): bool
    {
        return true;
    }

    protected function actAsAnother(int|string $actorId, int|string $userId): array
    {
        $GLOBALS['USER'] = (object) ['id' => (int) $userId, 'realuser' => (int) $actorId, 'loginascontext' => (object) ['id' => 5]];

        return ['context' => 5];
    }

    protected function supportsStringIds(): bool
    {
        return false;
    }
}
