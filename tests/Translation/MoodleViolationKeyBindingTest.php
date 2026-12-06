<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Translation;

use Middag\Framework\Http\Validation\ValidationErrorBag;
use Middag\Framework\Translation\Resolver\ViolationKeyMap;
use Middag\Framework\Http\ValidationErrorSerializer;
use Middag\Framework\Translation\StandaloneTranslator;
use Middag\Framework\Translation\TranslationProbeInterface;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Translation\MoodleTranslator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The translator `configure()` binds is the one the validation errors use: a
 * violation reaches the wire as a short dotted key in the `validators` domain,
 * and Moodle resolves it as a string id of the plugin's component.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
#[CoversClass(MoodleTranslator::class)]
final class MoodleViolationKeyBindingTest extends TranslatorTestCase
{
    #[Test]
    public function configureBindsTheTranslatorAndItsProbe(): void
    {
        $builder = $this->configured();

        self::assertSame(MoodleTranslator::class, $builder->findDefinition(TranslatorInterface::class)->getClass());
        self::assertSame(MoodleTranslator::class, $builder->findDefinition(TranslationProbeInterface::class)->getClass());
    }

    #[Test]
    public function theFrameworkDefaultsKeepTheBoundTranslator(): void
    {
        $builder = $this->configured();

        StandaloneTranslator::register($builder);

        self::assertSame(MoodleTranslator::class, $builder->findDefinition(TranslatorInterface::class)->getClass());
        self::assertFalse($builder->has(Translator::class), 'the standalone translator is not registered beside it');
    }

    #[Test]
    public function aViolationKeyResolvesAsAStringIdOfThePluginsComponent(): void
    {
        $translator = $this->translator();
        $violations = Validation::createValidator()->validate(['name' => ''], new Assert\Collection(['name' => new Assert\NotBlank()]));
        $errors = (new ValidationErrorBag(new ViolationKeyMap(), $translator))->fromViolations($violations);

        self::assertSame('validation.not_blank', $errors['name']->key);
        self::assertSame('validators', $errors['name']->domain);

        $wire = (new ValidationErrorSerializer($translator, $translator))->serialize($errors);

        self::assertSame('Fill this in', $wire['name']['message']);
        self::assertSame('validation.not_blank', $wire['name']['key']);
    }

    #[Test]
    public function theMessageFollowsTheLocale(): void
    {
        $GLOBALS['__middag_test_current_language'] = 'pt_br';
        $translator = $this->translator();
        $violations = Validation::createValidator()->validate(['name' => ''], new Assert\Collection(['name' => new Assert\NotBlank()]));
        $errors = (new ValidationErrorBag(new ViolationKeyMap(), $translator))->fromViolations($violations);

        $wire = (new ValidationErrorSerializer($translator, $translator))->serialize($errors);

        self::assertSame('Preencha', $wire['name']['message']);
    }

    private function configured(): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        return $builder;
    }
}
