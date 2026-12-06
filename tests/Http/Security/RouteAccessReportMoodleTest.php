<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security;

use Middag\Framework\Http\Console\RoutesAccessCommand;
use Middag\Framework\Http\Security\AccessRequirementReader;
use Middag\Framework\Http\Security\RouteAccessReport;
use Middag\Framework\Http\Security\RouteAccessRow;
use Middag\Moodle\Http\Routing\MoodleRouter;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessApiController;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessPageController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The framework's route access report and command run over the routes of the
 * library's router; the library ships no tool of its own.
 *
 * @internal
 */
#[CoversClass(MoodleRouter::class)]
final class RouteAccessReportMoodleTest extends TestCase
{
    #[Test]
    public function changedListsEveryUndeclaredRoute(): void
    {
        $router = $this->router();
        $rows = RouteAccessReport::fromRoutes($router->getRoutes(), new AccessRequirementReader(), authenticatorBound: true, sessionBound: true);
        $changed = array_values(array_map(
            static fn (RouteAccessRow $row): string => $row->name,
            array_filter($rows, static fn (RouteAccessRow $row): bool => $row->dependsOnTheDefault()),
        ));

        self::assertSame(['api_undeclared', 'page_undeclared'], $changed);

        $tester = new CommandTester(new RoutesAccessCommand($router->getRoutes(), new AccessRequirementReader(), true, true));
        $tester->execute(['--changed' => true, '--format' => 'json']);

        $json = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(['api_undeclared', 'page_undeclared'], array_column($json['routes'], 'name'));
        self::assertSame(0, $tester->getStatusCode());
    }

    #[Test]
    public function strictFailsOnDefaultRoutesAndListsOptOuts(): void
    {
        $tester = new CommandTester(new RoutesAccessCommand($this->router()->getRoutes(), new AccessRequirementReader(), true, true));
        $tester->execute(['--strict' => true]);

        self::assertSame(1, $tester->getStatusCode());
        $display = $tester->getDisplay();
        self::assertStringContainsString('page_undeclared', $display);
        self::assertStringContainsString('page_neutral', $display, 'the CSRF opt-out is listed');

        // Declared everywhere: strict passes.
        $declared = new MoodleRouter('local_producta');
        $declared->register('page_secured', '/page/secured', AccessPageController::class, 'secured');

        $tester = new CommandTester(new RoutesAccessCommand($declared->getRoutes(), new AccessRequirementReader(), true, true));
        $tester->execute(['--strict' => true]);
        self::assertSame(0, $tester->getStatusCode());
    }

    private function router(): MoodleRouter
    {
        $router = new MoodleRouter('local_producta');
        $router->register('page_undeclared', '/page/undeclared', AccessPageController::class, 'undeclared');
        $router->register('page_secured', '/page/secured', AccessPageController::class, 'secured');
        $router->register('page_open', '/page/open', AccessPageController::class, 'open');
        $router->register('page_neutral', '/page/neutral', AccessPageController::class, 'neutral', methods: ['POST']);
        $router->register('api_undeclared', '/api/undeclared', AccessApiController::class, 'undeclared');
        $router->register('api_orders', '/api/orders', AccessApiController::class, 'orders');

        return $router;
    }
}
