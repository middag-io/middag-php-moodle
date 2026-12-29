<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Language;

use core_cache\helper;
use Middag\Framework\Shared\Contract\InputTimeZoneProviderInterface;
use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Language\App\src\ChosenZone;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** @internal */
final class LanguageCasesTest extends MoodleTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The translator of that application is the one with no host. Here it is the one of Moodle.
        unlink($this->project->directory . '/config/services.php');
        // The library keeps there which missing text it told.
        helper::purge_by_definition('local_cases', 'app');
    }

    /** The label of a field takes a key and no value, so it runs only the cases with none. */
    public static function cases(): iterable
    {
        yield from parent::cases();

        foreach (['l01', 'l03'] as $id) {
            yield $id . ' ' . LanguageAdapter::LABEL => [$id, LanguageAdapter::LABEL];
        }
    }

    protected static function paths(): array
    {
        return [LanguageAdapter::SERVICE];
    }

    protected static function set(): string
    {
        return 'language';
    }

    protected static function known(): array
    {
        return self::ofTheFramework('l13') + [
            'l03 service' => new Known(Outcome::Missing, 'The key appears. The translator of Moodle writes no line about it, so nobody is told. The label of a field with the same key is told, once.', [1 => ['told'], 2 => ['told']]),
            'l21' => new Known(Outcome::NotHere, 'There is always a host here, and the hour is of the zone of the person or of the site, so nobody runs step 1. The zone that the application chose is right.', notRun: [1]),
        ];
    }

    protected function adjust(ContainerBuilder $builder, string $projectDir): void
    {
        if (ChosenZone::$name !== null) {
            $builder->setAlias(InputTimeZoneProviderInterface::class, ChosenZone::class);
        }
    }

    protected function adapter(array $suite, array $case, string $path): LanguageAdapter
    {
        return new LanguageAdapter($suite, $path, $this->project->directory);
    }
}
