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
use context_user;
use core\session\manager;
use Middag\Framework\Form\AbstractForm;
use Middag\Framework\Form\ConditionEvaluator;
use Middag\Framework\Form\Contract\FormValidatorInterface;
use Middag\Framework\Form\FieldFactory;
use Middag\Framework\Form\FormValidator;
use Middag\Framework\Form\Validation\ViolationMessages;
use Middag\Framework\Http\ArgumentResolver\FormValueResolver;
use Middag\Framework\Translation\Resolver\ViolationKeyMap;
use Middag\Moodle\Form\DraftFileFormResolver;
use Middag\Moodle\Form\DraftFileValueMapper;
use Middag\Moodle\Form\MformFieldMapper;
use Middag\Moodle\Form\MformRenderer;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Ui\Form\FileValue;
use PHPUnit\Framework\Attributes\Test;
use stored_file;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\Validator\Validation;

/**
 * A file that a person chose in the standard form of Moodle: the page sends the
 * number of a draft area, with a real one of the site behind it (FORM-01).
 *
 * @internal
 */
final class FileOfAFormTest extends MoodleSiteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        global $PAGE;
        $PAGE->set_context(context_system::instance());
        $PAGE->set_url('/');
    }

    #[Test]
    public function theFileThatThePersonChoseIsAcceptedAndCanBeStored(): void
    {
        $file = $this->draft('paper.pdf', 'content');
        $form = $this->send(['title' => 'A', 'paper' => (string) $file->get_itemid()]);

        self::assertSame([], $form->errors());
        $value = $form->validated()['paper'];
        self::assertInstanceOf(FileValue::class, $value);
        self::assertSame(['paper.pdf', 7], [$value->name, $value->size]);

        $context = context_system::instance()->id;
        self::assertTrue((new DraftFileValueMapper())->saveToFileArea($value, $context, 'local_fixtureone', 'paper', 1));
        $stored = get_file_storage()->get_file($context, 'local_fixtureone', 'paper', 1, '/', 'paper.pdf');
        self::assertInstanceOf(stored_file::class, $stored);
        self::assertSame('content', $stored->get_content());
        get_file_storage()->delete_area_files($context, 'local_fixtureone', 'paper');
    }

    /**
     * Moodle sends the number of an empty area when nobody chose a file.
     */
    #[Test]
    public function anEmptyAreaIsNoFile(): void
    {
        $empty = (string) file_get_unused_draft_itemid();

        self::assertSame(['paper'], array_keys($this->send(['title' => 'A', 'paper' => $empty])->errors()));

        $optional = $this->send(['title' => 'A', 'paper' => $empty], false);
        self::assertSame([], $optional->errors());
        self::assertNull($optional->validated()['paper']);
    }

    #[Test]
    public function theFileOfAnotherPersonIsNoFile(): void
    {
        $file = $this->draft('paper.pdf', 'content');
        manager::set_user($this->userWith([]));

        self::assertSame(['paper'], array_keys($this->send(['title' => 'A', 'paper' => (string) $file->get_itemid()])->errors()));
    }

    #[Test]
    public function theLimitsOfTheFieldHold(): void
    {
        self::assertSame(['paper'], array_keys($this->send(['title' => 'A', 'paper' => (string) $this->draft('paper.pdf', str_repeat('x', 101))->get_itemid()])->errors()));
        self::assertSame(['paper'], array_keys($this->send(['title' => 'A', 'paper' => (string) $this->draft('paper.txt', 'x')->get_itemid()])->errors()));
        self::assertSame(['paper'], array_keys($this->send(['title' => 'A', 'paper' => 'abc'])->errors()));
    }

    /**
     * The person forgot another field: the page comes back with the same area.
     */
    #[Test]
    public function theFileIsStillThereWhenThePageComesBackWithAnError(): void
    {
        $area = (string) $this->draft('paper.pdf', 'content')->get_itemid();
        $form = $this->send(['title' => '', 'paper' => $area]);

        self::assertSame(['title'], array_keys($form->errors()));
        self::assertMatchesRegularExpression('/<input[^>]*name="paper"[^>]*value="' . $area . '"/', (string) (new MformRenderer(new MformFieldMapper()))->render($form)->body);
    }

    private function draft(string $name, string $content): stored_file
    {
        global $USER;

        return get_file_storage()->create_file_from_string([
            'contextid' => context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => $name,
        ], $content);
    }

    /**
     * @param array<string, string> $fields
     */
    private function send(array $fields, bool $required = true): AbstractForm
    {
        $form = new class($this->validator(), $required) extends AbstractForm {
            public function __construct(FormValidatorInterface $validator, private readonly bool $required)
            {
                parent::__construct($validator);
            }

            public function schema(): array
            {
                $paper = FieldFactory::file('paper')->accept(['.pdf'])->maxSize(100);

                return [FieldFactory::text('title')->required(), $this->required ? $paper->required() : $paper];
            }
        };
        $forms = new ServiceLocator([$form::class => static fn (): AbstractForm => $form]);
        $resolver = new DraftFileFormResolver(new FormValueResolver($forms), $forms);
        [$resolved] = $resolver->resolve(Request::create('/', 'POST', $fields), new ArgumentMetadata('form', $form::class, false, false, null));
        self::assertInstanceOf(AbstractForm::class, $resolved);

        return $resolved;
    }

    private function validator(): FormValidatorInterface
    {
        return new FormValidator(new ConditionEvaluator(), Validation::createValidator(), new ViolationMessages(new ViolationKeyMap()));
    }
}
