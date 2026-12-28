<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Conformance;

use Middag\Framework\Http\Conformance\ResponseEmitterConformanceTestCase;
use Middag\Moodle\Http\MoodleResponseEmitter;
use Middag\Moodle\Logging\ErrorLogLogger;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The emitter passes the framework's conformance kit, which runs each clause
 * in a child `php -S` process because `header()` and `flush()` are ignored by
 * the CLI.
 *
 * @internal
 */
#[CoversClass(MoodleResponseEmitter::class)]
final class MoodleResponseEmitterConformanceTest extends ResponseEmitterConformanceTestCase
{
    protected function hostBootstrapFile(): string
    {
        return __DIR__ . '/Fixture/host-bootstrap.php';
    }

    protected function emitterExpression(): string
    {
        return 'new \\' . MoodleResponseEmitter::class . ('(new \\' . ErrorLogLogger::class . '())');
    }
}
