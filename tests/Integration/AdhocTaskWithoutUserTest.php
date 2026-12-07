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

use local_fixtureone\app\Kernel as FixtureOne;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommand;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommandHandler;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * A message queued without a user, as work dispatched from an anonymous route
 * is, runs under Moodle's real cron as no user, not as the cron user, who is
 * the administrator: its handler holds none of the administrator's
 * capabilities (MDL-027, items 5 and 17).
 *
 * @internal
 */
#[CoversNothing]
final class AdhocTaskWithoutUserTest extends MoodleSiteTestCase
{
    /**
     * @param list<UserContextStamp> $stamps
     */
    #[Test]
    #[DataProvider('noUser')]
    public function theHandlerRunsAsNoUserAndHoldsNoAdministratorCapability(array $stamps): void
    {
        $marker = 'capcheck' . bin2hex(random_bytes(4));
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $bus->dispatch(new FixtureCommand($marker), $stamps);

        $cron = self::runCron();

        self::assertSame([0], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
        self::assertSame('0', $this->recorded('cap_' . $marker), 'the handler must not hold moodle/site:config: ' . $cron);
        unset_config('run_' . $marker, 'local_fixtureone');
        unset_config('cap_' . $marker, 'local_fixtureone');
    }

    /**
     * @return iterable<string, array{list<UserContextStamp>}>
     */
    public static function noUser(): iterable
    {
        yield 'no stamp' => [[]];

        yield 'an explicit null stamp' => [[new UserContextStamp(null)]];
    }

    private function recorded(string $name): ?string
    {
        global $DB;

        $value = $DB->get_field('config_plugins', 'value', ['plugin' => 'local_fixtureone', 'name' => $name]);

        return \is_string($value) ? $value : null;
    }
}
