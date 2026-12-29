<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Setting;

use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\Framework\Tests\Cases\CaseSet;
use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use Middag\Moodle\Tests\Cases\Host\PluginApplication;
use PHPUnit\Framework\Attributes\Test;

/** @internal */
final class SettingCasesTest extends MoodleTestCase
{
    private ?SettingAdapter $settings = null;

    protected function tearDown(): void
    {
        $this->settings?->clear();
        parent::tearDown();
    }

    /** The order of the sources, with the one that was not used. */
    #[Test]
    public function whatConfigPhpFixesWinsAndTheScreenIsRemembered(): void
    {
        $adapter = $this->adapter(CaseSet::named('setting')->suite, [], '');

        $adapter->load(['sources' => [['environment', ['retries' => '5']], ['screen', ['retries' => 7]]]]);
        self::assertSame(['value' => 5, 'origin' => 'environment', 'overridden' => ['screen']], $adapter->value(['name' => 'retries']));

        $adapter->load(['sources' => [['environment', ['note' => 'many']], ['screen', ['note' => 'one']]]]);
        self::assertSame(['value' => 'many', 'origin' => 'environment', 'overridden' => ['screen']], $adapter->value(['name' => 'note']));
    }

    protected static function set(): string
    {
        return 'setting';
    }

    protected static function known(): array
    {
        $noGood = 'Nobody answers `ok`: the library has no declaration of the settings, so nothing says that what was loaded is good. The value and its origin are as the case says.';

        return [
            's12' => new Known(Outcome::Missing, $noGood, [1 => ['ok'], 3 => ['ok']]),
            's13' => new Known(Outcome::Missing, 'The library reads a text, and has no declaration of what is required. An empty text gives the default that the caller says.', [1 => ['ok', 'errors', 'values']]),
            's14' => new Known(Outcome::Missing, $noGood, [1 => ['ok']]),
            's15' => new Known(Outcome::Missing, $noGood, [1 => ['ok']]),
            's32' => new Known(Outcome::Missing, $noGood, [1 => ['ok']]),
        ];
    }

    protected function adapter(array $suite, array $case, string $path): SettingAdapter
    {
        $application = new PluginApplication($this->project->directory, ['environment' => 'test']);

        return $this->settings = new SettingAdapter($suite, $application->container()->get(ConfigResolverInterface::class));
    }
}
