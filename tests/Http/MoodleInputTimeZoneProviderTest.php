<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http;

use DateTimeImmutable;
use DateTimeZone;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Framework\Shared\Contract\InputTimeZoneProviderInterface;
use Middag\Framework\Shared\Date\IsoDateParser;
use Middag\Framework\Shared\Date\UtcInputTimeZoneProvider;
use Middag\Moodle\Http\MoodleInputTimeZoneProvider;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The input time zone of the date rule is the current Moodle user's time zone,
 * with a forced site time zone first (MDL-028, item 47). The unit bootstrap's
 * `core_date` stand-in follows the order of `core_date::get_user_timezone()`.
 *
 * @internal
 */
#[CoversClass(MoodleInputTimeZoneProvider::class)]
final class MoodleInputTimeZoneProviderTest extends TestCase
{
    private mixed $user = null;

    private bool $hadUser = false;

    private mixed $forceTimeZone = null;

    private bool $hadForceTimeZone = false;

    protected function setUp(): void
    {
        $this->hadUser = \array_key_exists('USER', $GLOBALS);
        $this->user = $GLOBALS['USER'] ?? null;

        if (!isset($GLOBALS['CFG']) || !\is_object($GLOBALS['CFG'])) {
            $GLOBALS['CFG'] = new stdClass();
        }

        $this->hadForceTimeZone = property_exists($GLOBALS['CFG'], 'forcetimezone');
        $this->forceTimeZone = $GLOBALS['CFG']->forcetimezone ?? null;
        unset($GLOBALS['CFG']->forcetimezone, $GLOBALS['__middag_test_user_tz'], $GLOBALS['__middag_test_server_tz']);
    }

    protected function tearDown(): void
    {
        if ($this->hadUser) {
            $GLOBALS['USER'] = $this->user;
        } else {
            unset($GLOBALS['USER']);
        }

        if ($this->hadForceTimeZone) {
            $GLOBALS['CFG']->forcetimezone = $this->forceTimeZone;
        } else {
            unset($GLOBALS['CFG']->forcetimezone);
        }

        unset($GLOBALS['__middag_test_user_tz'], $GLOBALS['__middag_test_server_tz']);
    }

    #[Test]
    public function itIsTheTimeZoneOfTheCurrentUser(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 5, 'timezone' => 'America/Sao_Paulo'];

        self::assertSame('America/Sao_Paulo', (new MoodleInputTimeZoneProvider())->inputTimeZone()->getName());
    }

    #[Test]
    public function aDateTimeWithoutAnOffsetIsReadInTheUsersTimeZone(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 5, 'timezone' => 'America/Sao_Paulo'];

        $read = (new IsoDateParser(new MoodleInputTimeZoneProvider()))->parseFormInput('2026-12-11T10:00');

        self::assertInstanceOf(DateTimeImmutable::class, $read);
        self::assertSame('2026-12-11T13:00:00Z', $read->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'));
    }

    #[Test]
    public function aCalendarDateIsMidnightInTheUsersTimeZone(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 5, 'timezone' => 'America/Sao_Paulo'];

        $read = (new IsoDateParser(new MoodleInputTimeZoneProvider()))->parseFormInput('2026-12-11');

        self::assertInstanceOf(DateTimeImmutable::class, $read);
        self::assertSame('2026-12-11T03:00:00Z', $read->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'));
    }

    #[Test]
    public function aForcedSiteTimeZoneWinsOverTheUsersOwn(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 5, 'timezone' => 'America/Sao_Paulo'];
        $GLOBALS['CFG']->forcetimezone = 'Europe/Lisbon';

        $provider = new MoodleInputTimeZoneProvider();
        self::assertSame('Europe/Lisbon', $provider->inputTimeZone()->getName());

        $read = (new IsoDateParser($provider))->parseFormInput('2026-12-11T10:00');
        self::assertInstanceOf(DateTimeImmutable::class, $read);
        self::assertSame('2026-12-11T10:00:00Z', $read->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'));
    }

    #[Test]
    public function forceTimeZoneNinetyNineLeavesTheUsersOwn(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 5, 'timezone' => 'America/Sao_Paulo'];
        $GLOBALS['CFG']->forcetimezone = '99';

        self::assertSame('America/Sao_Paulo', (new MoodleInputTimeZoneProvider())->inputTimeZone()->getName());
    }

    #[Test]
    public function theUsersDefaultAndNoUserAreTheServerTimeZone(): void
    {
        $GLOBALS['__middag_test_server_tz'] = 'Asia/Tokyo';
        $provider = new MoodleInputTimeZoneProvider();

        $GLOBALS['USER'] = (object) ['id' => 5, 'timezone' => '99'];
        self::assertSame('Asia/Tokyo', $provider->inputTimeZone()->getName());

        unset($GLOBALS['USER']);
        self::assertSame('Asia/Tokyo', $provider->inputTimeZone()->getName());
    }

    #[Test]
    public function itIsAskedOnEveryRead(): void
    {
        $provider = new MoodleInputTimeZoneProvider();

        $GLOBALS['USER'] = (object) ['id' => 5, 'timezone' => 'America/Sao_Paulo'];
        self::assertSame('America/Sao_Paulo', $provider->inputTimeZone()->getName());

        $GLOBALS['USER'] = (object) ['id' => 6, 'timezone' => 'Europe/Berlin'];
        self::assertSame('Europe/Berlin', $provider->inputTimeZone()->getName());
    }

    #[Test]
    public function theBootstrapLeavesTheFrameworkDefaultInPlace(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        self::assertFalse($builder->has(InputTimeZoneProviderInterface::class));

        FrameworkDefaults::register($builder);

        self::assertSame(UtcInputTimeZoneProvider::class, $builder->findDefinition(InputTimeZoneProviderInterface::class)->getClass());
    }

    #[Test]
    public function thePluginBindsItByTheInterfaceIdBeforeOrAfterTheDefaults(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 5, 'timezone' => 'America/Sao_Paulo'];

        foreach ([true, false] as $bindFirst) {
            $builder = new ContainerBuilder();

            if ($bindFirst) {
                $builder->register(InputTimeZoneProviderInterface::class, MoodleInputTimeZoneProvider::class);
            }

            FrameworkDefaults::register($builder);

            if (!$bindFirst) {
                $builder->register(InputTimeZoneProviderInterface::class, MoodleInputTimeZoneProvider::class);
            }

            self::assertSame(MoodleInputTimeZoneProvider::class, $builder->findDefinition(InputTimeZoneProviderInterface::class)->getClass());

            $parser = $builder->get(IsoDateParser::class);
            self::assertInstanceOf(IsoDateParser::class, $parser);

            $read = $parser->parseFormInput('2026-12-11T10:00');
            self::assertInstanceOf(DateTimeImmutable::class, $read);
            self::assertSame('2026-12-11T13:00:00Z', $read->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'));
        }
    }
}
