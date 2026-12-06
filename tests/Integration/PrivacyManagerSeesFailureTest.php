<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use context_system;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\contextlist_collection;
use core_privacy\manager;
use core_privacy\manager_observer;
use Middag\Moodle\Tests\Integration\Fixture\FixturePrivacyRepository;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Throwable;

/**
 * Moodle's own privacy manager runs the fixture product's provider, which
 * delegates to the library: a failing repository reaches the manager's
 * observer as a failure of the component, so the request is not complete.
 *
 * @internal
 */
#[CoversNothing]
final class PrivacyManagerSeesFailureTest extends MoodleSiteTestCase
{
    private const string COMPONENT = 'local_fixtureone';

    #[Test]
    public function theManagerRunsTheProductProviderAndSeesItsFailure(): void
    {
        $user = $this->userWith([]);
        $manager = new manager();
        $observer = new class implements manager_observer {
            /** @var list<array{string, string, string}> */
            public array $failures = [];

            public function handle_component_failure($e, $component, $interface, $methodname, array $params): void
            {
                $this->failures[] = [(string) $component, (string) $methodname, $e instanceof Throwable ? $e->getMessage() : ''];
            }
        };
        $manager->set_observer($observer);

        // Without the flag the product answers like any component.
        ob_start();
        $manager->get_contexts_for_userid((int) $user->id);
        ob_end_clean();
        self::assertSame([], $this->failuresOf($observer->failures));

        $flag = FixturePrivacyRepository::failureFlag(self::COMPONENT);
        touch($flag);

        try {
            ob_start();
            $found = $manager->get_contexts_for_userid((int) $user->id);
            $approved = new contextlist_collection((int) $user->id);
            $approved->add_contextlist(new approved_contextlist($user, self::COMPONENT, [context_system::instance()->id]));
            $manager->delete_data_for_user($approved);
            ob_end_clean();
        } finally {
            unlink($flag);
        }

        self::assertNull($found->get_contextlist_for_component(self::COMPONENT));
        self::assertSame([
            [self::COMPONENT, 'get_contexts_for_userid', 'The privacy repository of local_fixtureone fails on purpose for an integration test.'],
            [self::COMPONENT, 'delete_data_for_user', 'The privacy repository of local_fixtureone fails on purpose for an integration test.'],
        ], $this->failuresOf($observer->failures));
    }

    /**
     * @param list<array{string, string, string}> $failures
     *
     * @return list<array{string, string, string}>
     */
    private function failuresOf(array $failures): array
    {
        return array_values(array_filter($failures, static fn (array $failure): bool => $failure[0] === self::COMPONENT));
    }
}
