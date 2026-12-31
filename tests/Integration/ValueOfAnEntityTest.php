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

use Middag\Framework\Kernel\Enum\ConfigSource;
use Middag\Moodle\Config\MoodleConfigResolver;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * A value that the screen saved for an entity, beside a general one that
 * `config.php` fixes, on a real site.
 *
 * @internal
 */
#[CoversClass(MoodleConfigResolver::class)]
final class ValueOfAnEntityTest extends MoodleSiteTestCase
{
    private const string PLUGIN = 'local_fixtureone';

    /** What each setting has: fixed in general, fixed for the entity, saved for the entity. */
    private const array SETTINGS = [
        'affected' => ['general', null, 'own'],
        'fixed' => ['general', 'fixed for br', 'own'],
        'equal' => ['general', null, 'general'],
        'blank' => ['general', null, ''],
        'alone' => [null, null, 'own'],
    ];

    /** @var null|array<string, array<string, string>> */
    private ?array $forced = null;

    protected function setUp(): void
    {
        global $CFG;

        parent::setUp();

        $this->forced = $CFG->forced_plugin_settings ?? null;
        $fixed = [];

        foreach (self::SETTINGS as $name => [$general, $ofTheEntity, $saved]) {
            $fixed += array_filter(['it_' . $name => $general, 'it_' . $name . '_br' => $ofTheEntity], is_string(...));
            set_config('it_' . $name . '_br', $saved, self::PLUGIN);
        }

        $CFG->forced_plugin_settings = [self::PLUGIN => $fixed];
    }

    protected function tearDown(): void
    {
        global $CFG;

        $CFG->forced_plugin_settings = $this->forced ?? [];

        foreach (array_keys(self::SETTINGS) as $name) {
            unset_config('it_' . $name . '_br', self::PLUGIN);
        }

        parent::tearDown();
    }

    #[Test]
    public function theClosestValueWinsAndTheOriginSaysWhatItHid(): void
    {
        $resolver = new MoodleConfigResolver(self::PLUGIN);
        $answers = [];

        foreach (array_keys(self::SETTINGS) as $name) {
            $origin = $resolver->origin('it_' . $name, 'br');
            $answers[$name] = [$resolver->get('it_' . $name, 'br'), $origin->source, $origin->name, $origin->overridden];
        }

        self::assertSame([
            'affected' => ['own', ConfigSource::Screen, self::PLUGIN . '/it_affected_br', [ConfigSource::Environment]],
            'fixed' => ['fixed for br', ConfigSource::Environment, self::PLUGIN . '/it_fixed_br', [ConfigSource::Screen]],
            'equal' => ['general', ConfigSource::Screen, self::PLUGIN . '/it_equal_br', [ConfigSource::Environment]],
            'blank' => ['general', ConfigSource::Environment, self::PLUGIN . '/it_blank', []],
            'alone' => ['own', ConfigSource::Screen, self::PLUGIN . '/it_alone_br', []],
        ], $answers);
        self::assertSame('general', $resolver->get('it_affected', 'pt'), 'an entity with no value of its own');
        self::assertSame('general', $resolver->get('it_affected'));
    }

    /** The list that an administrator runs before the update, as it is in UPGRADING.md. */
    #[Test]
    public function theListNamesTheSettingsWhoseAnswerChanges(): void
    {
        global $CFG, $DB;

        $guide = (string) file_get_contents(dirname(__DIR__, 2) . '/UPGRADING.md');
        self::assertSame(1, preg_match('/^require __DIR__ \. \'\/config\.php\';\n(.*?)^```$/ms', $guide, $found));
        $script = (string) tempnam(sys_get_temp_dir(), 'it-list-');
        file_put_contents($script, "<?php\n" . $found[1]);

        ob_start();

        try {
            require $script;
        } finally {
            $said = (string) ob_get_clean();
            unlink($script);
        }

        self::assertSame(
            "local_fixtureone: it_affected_br wins over it_affected\n"
            . "local_fixtureone: it_blank_br wins over it_blank, only where the setting accepts a blank\n",
            $said,
        );
    }
}
