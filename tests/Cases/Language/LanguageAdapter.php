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

use core_component;
use DateTimeZone;
use LogicException;
use Middag\Framework\Shared\Date\IsoDateParser;
use Middag\Framework\Tests\Cases\Applications;
use Middag\Framework\Tests\Cases\Language\App\src\ChosenZone;
use Middag\Framework\Tests\Cases\Language\App\src\LabelForm;
use Middag\Framework\Tests\Cases\Language\App\src\Services;
use Middag\Framework\Tests\Cases\Language\Told;
use Middag\Framework\Translation\CatalogueComparison;
use Middag\Ui\Shared\Enum\RenderTarget;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * The texts of the cases are the ones of the plugin, in `lang/en` and in
 * `lang/pt_br`, as Moodle reads them, and the language is the one of the page.
 */
final class LanguageAdapter
{
    public const string SERVICE = 'service';

    public const string LABEL = 'label';

    private Told $told;

    private ?Services $services = null;

    /** @param array<string, mixed> $suite */
    public function __construct(private readonly array $suite, private readonly string $path, private readonly string $folder)
    {
        $this->told = new Told();

        foreach ($suite['texts'] as $language => $texts) {
            if (array_intersect_key(self::file(self::locale($language)), $texts) != array_map(self::asInMoodle(...), $texts)) {
                throw new LogicException("The texts of the plugin in {$language} are not the ones of the cases.");
            }
        }
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function text(array $step): array
    {
        $this->services ??= $this->services();
        $before = force_current_language(self::locale($step['language']));

        try {
            if ($this->path === self::SERVICE) {
                $values = $step['values'] ?? [];
                $values += $step['key'] === 'files' ? ['%count%' => $values['n']] : [];
                $text = $this->services->translator->trans($step['key'], $values);
            } else {
                LabelForm::$key = $step['key'];
                $page = json_encode($this->services->renderers->get(RenderTarget::Props)->render($this->services->form), JSON_THROW_ON_ERROR);
                $text = json_decode($page, true, 512, JSON_THROW_ON_ERROR)['props']['schema'][0]['props']['label'];
            }
        } finally {
            force_current_language($before);
        }

        // Moodle writes the place of a value as {$a->name}, and the case as {name}.
        return ['text' => preg_replace('/\{\$a->(\w+)\}/', '{$1}', $text), 'told' => $this->told->texts];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function compare(array $step): array
    {
        // The texts that Moodle asks of a plugin are in no case.
        $of = fn (string $language): array => array_filter(self::file($language), fn (string $key): bool => $this->isOfTheCases($key), ARRAY_FILTER_USE_KEY);
        $different = CatalogueComparison::between($of(self::locale($this->suite['reference'])), $of(self::locale($step['language'])));

        return ['missing' => $different->missing, 'extra' => $different->extra, 'values' => $different->values];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function typed(array $step): array
    {
        global $USER;

        ChosenZone::$name = $step['chosen'] ?? null;
        [$before, $USER->timezone] = [$USER->timezone, $step['host'] ?? $USER->timezone];

        try {
            $instant = (new IsoDateParser($this->services()->zone))->parseFormInput($step['text']);
        } finally {
            [$USER->timezone, ChosenZone::$name] = [$before, null];
        }

        return ['at' => $instant?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')];
    }

    private function services(): Services
    {
        $console = Applications::start($this->folder, environment: 'test', logger: $this->told)->console();
        $console->setAutoExit(false);
        (new ApplicationTester($console))->run(['command' => 'services']);

        return Services::$received;
    }

    /** @return array<string, string> the texts of one language, as the plugin wrote them */
    private static function file(string $language): array
    {
        $string = [];

        require core_component::get_component_directory('local_cases') . "/lang/{$language}/local_cases.php";

        return $string;
    }

    private function isOfTheCases(string $key): bool
    {
        return array_filter($this->suite['texts'], static fn (array $texts): bool => isset($texts[$key])) !== [];
    }

    /** @param array<string, string>|string $text one form and many are the two sides of a bar */
    private static function asInMoodle(array|string $text): string
    {
        return (string) preg_replace('/\{(\w+)\}/', '{\$a->$1}', is_array($text) ? "{$text['one']}|{$text['other']}" : $text);
    }

    private static function locale(string $language): string
    {
        return strtolower(str_replace('-', '_', $language));
    }
}
