<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Logging\Fixture;

use core\exception\require_login_exception;
use core\exception\required_capability_exception;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Attribute\Csrf;
use RuntimeException;
use Symfony\Component\HttpKernel\Attribute\WithLogLevel;

/**
 * Actions that each fail with another exception, for the log level tests.
 *
 * @internal
 */
#[Auth(login: false)]
#[Csrf(disabled: true)]
final class FailingController
{
    public function capability(): never
    {
        throw new required_capability_exception('nopermissions');
    }

    public function login(): never
    {
        throw new require_login_exception('requireloginerror');
    }

    public function attribute(): never
    {
        throw new LevelledFailure('the class declares its level');
    }

    public function mapped(): never
    {
        throw new MappedFailure('the host mapped it');
    }

    public function both(): never
    {
        throw new MappedAndLevelledFailure('the mapping wins over the class');
    }

    public function plain(): never
    {
        throw new RuntimeException('no level anywhere');
    }
}

/** @internal */
#[WithLogLevel('warning')]
class LevelledFailure extends RuntimeException {}

/** @internal */
final class MappedFailure extends RuntimeException {}

/** @internal */
#[WithLogLevel('warning')]
final class MappedAndLevelledFailure extends RuntimeException {}
