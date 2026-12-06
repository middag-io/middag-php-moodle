<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Attribute\Csrf;
use Symfony\Component\HttpFoundation\Response;

/**
 * An action that receives the fixture greeter as an argument.
 *
 * @internal
 */
#[Auth(login: false)]
#[Csrf(disabled: true)]
final class GreeterController
{
    public function greet(FixtureGreeter $greeter): Response
    {
        return new Response($greeter->greet());
    }
}
