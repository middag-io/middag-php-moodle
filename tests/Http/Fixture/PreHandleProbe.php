<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Fixture;

use Middag\Moodle\Http\Contract\MoodleControllerInterface;
use Psr\Container\ContainerInterface;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A Moodle controller that records the steps the kernel runs around it, in
 * {@see self::$events}, and runs the course and enrolment check of
 * `require_login($course, $cm)` in `preHandle()` when it has a course.
 *
 * @internal
 */
final class PreHandleProbe implements MoodleControllerInterface
{
    /** @var list<string> */
    public static array $events = [];

    public static mixed $course = null;

    private ?Request $request = null;

    public function setContainer(ContainerInterface $container): ?ContainerInterface
    {
        return null;
    }

    public function setRequest(Request $request): void
    {
        self::$events[] = 'setRequest';
        $this->request = $request;
    }

    public function handle(): void {}

    public function preHandle(): void
    {
        self::$events[] = 'preHandle:' . ($this->request instanceof Request ? 'request' : 'no-request');

        if (self::$course !== null) {
            require_login(self::$course, false, new stdClass());
        }
    }

    public function show(): Response
    {
        self::$events[] = 'action';

        return new Response('shown');
    }
}
