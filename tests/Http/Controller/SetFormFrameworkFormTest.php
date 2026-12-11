<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Controller;

use core\exception\coding_exception;
use Middag\Framework\Form\AbstractForm;
use Middag\Framework\Form\Contract\FormValidatorInterface;
use Middag\Framework\Form\FieldFactory;
use Middag\Moodle\Http\Controller\AbstractController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpFoundation\Request;

/**
 * `setForm()` builds a form named by its class: a framework form with the
 * validator the container binds, a `moodleform` as Moodle builds it, and any
 * other class fails with a message that says how to build it.
 *
 * @internal
 */
#[CoversClass(AbstractController::class)]
final class SetFormFrameworkFormTest extends TestCase
{
    #[Test]
    public function aFrameworkFormIsBuiltWithTheContainerValidator(): void
    {
        $validator = new SetFormValidator();
        $controller = $this->controller([FormValidatorInterface::class => $validator]);

        $controller->setForm(SetFormFrameworkForm::class, ['ignored' => true]);

        $form = $controller->form();
        self::assertInstanceOf(SetFormFrameworkForm::class, $form);
        self::assertSame($validator, $form->validator());

        // The built form works: it hydrates and validates through that validator.
        $form->hydrate(['name' => 'Ada']);
        $form->validate();
        self::assertSame(['name' => 'checked'], $form->errors());
        self::assertSame(['name' => 'Ada'], $validator->values);
    }

    #[Test]
    public function theValidatorIsASubscribedService(): void
    {
        self::assertSame('?' . FormValidatorInterface::class, SetFormController::getSubscribedServices()[FormValidatorInterface::class] ?? null);
    }

    #[Test]
    public function aFrameworkFormWithNoRequiredArgumentIsBuiltWithoutTheContainer(): void
    {
        $controller = new SetFormController();
        $controller->setRequest(new Request());

        $controller->setForm(SetFormNoArgumentForm::class);

        self::assertInstanceOf(SetFormNoArgumentForm::class, $controller->form());
    }

    #[Test]
    public function aFrameworkFormThatNeedsMoreFailsWithHowToBuildIt(): void
    {
        $controller = $this->controller([FormValidatorInterface::class => new SetFormValidator()]);

        $this->expectException(coding_exception::class);
        $this->expectExceptionMessage('require nothing else. Declare it as an argument of the action');

        $controller->setForm(SetFormNeedsMoreForm::class);
    }

    #[Test]
    public function aFrameworkFormWithoutABoundValidatorFails(): void
    {
        $controller = $this->controller([]);

        $this->expectException(coding_exception::class);
        $this->expectExceptionMessage("the controller's container has none");

        $controller->setForm(SetFormFrameworkForm::class);
    }

    #[Test]
    public function aClassThatIsNeitherFailsWithHowToBuildIt(): void
    {
        $controller = $this->controller([]);

        $this->expectException(coding_exception::class);
        $this->expectExceptionMessage("The form class 'stdClass' is neither a framework form");

        $controller->setForm(stdClass::class);
    }

    #[Test]
    #[DataProvider('constructorsThatDoNotTakeTheValidator')]
    public function aRequiredFirstParameterThatIsNotTheValidatorFailsWithHowToBuildIt(string $form): void
    {
        $controller = $this->controller([FormValidatorInterface::class => new SetFormValidator()]);

        $this->expectException(coding_exception::class);
        $this->expectExceptionMessage("The form class '" . $form . "' needs more than the form validator to be built: its constructor must take a " . FormValidatorInterface::class . ' first and require nothing else.');

        $controller->setForm($form);
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function constructorsThatDoNotTakeTheValidator(): iterable
    {
        yield 'one parameter of another type' => [SetFormOtherTypeForm::class];

        yield 'one untyped parameter' => [SetFormUntypedForm::class];
    }

    #[Test]
    public function aUnionTypeThatAcceptsTheValidatorGetsIt(): void
    {
        $validator = new SetFormValidator();
        $controller = $this->controller([FormValidatorInterface::class => $validator]);

        $controller->setForm(SetFormUnionForm::class);

        $form = $controller->form();
        self::assertInstanceOf(SetFormUnionForm::class, $form);
        self::assertSame($validator, $form->given);
    }

    #[Test]
    public function anOptionalValidatorGetsTheContainerOneWhenItIsBound(): void
    {
        $validator = new SetFormValidator();
        $controller = $this->controller([FormValidatorInterface::class => $validator]);

        $controller->setForm(SetFormOptionalValidatorForm::class);

        $form = $controller->form();
        self::assertInstanceOf(SetFormOptionalValidatorForm::class, $form);
        self::assertSame($validator, $form->given);
    }

    #[Test]
    public function anOptionalValidatorIsLeftOutWhenNoneIsBound(): void
    {
        $controller = $this->controller([]);

        $controller->setForm(SetFormOptionalValidatorForm::class);

        $form = $controller->form();
        self::assertInstanceOf(SetFormOptionalValidatorForm::class, $form);
        self::assertNull($form->given);
    }

    /**
     * @param array<string, mixed> $services
     */
    private function controller(array $services): SetFormController
    {
        $controller = new SetFormController();
        $controller->setRequest(new Request());
        $controller->setContainer(new class($services) implements ContainerInterface {
            /** @param array<string, mixed> $services */
            public function __construct(private array $services) {}

            public function get(string $id): mixed
            {
                if (!array_key_exists($id, $this->services)) {
                    throw new class('not found') extends RuntimeException implements NotFoundExceptionInterface {};
                }

                return $this->services[$id];
            }

            public function has(string $id): bool
            {
                return array_key_exists($id, $this->services);
            }
        });

        return $controller;
    }
}

/** @internal */
final class SetFormController extends AbstractController
{
    public function form(): mixed
    {
        return $this->form;
    }
}

/** @internal */
final class SetFormFrameworkForm extends AbstractForm
{
    public function schema(): array
    {
        return [FieldFactory::text('name')];
    }

    public function validator(): FormValidatorInterface
    {
        return $this->validator;
    }
}

/** @internal */
final class SetFormNeedsMoreForm extends AbstractForm
{
    public function __construct(FormValidatorInterface $validator, public readonly stdClass $service)
    {
        parent::__construct($validator);
    }

    public function schema(): array
    {
        return [];
    }
}

/** @internal */
final class SetFormNoArgumentForm extends AbstractForm
{
    public function __construct()
    {
        parent::__construct(new SetFormValidator());
    }

    public function schema(): array
    {
        return [];
    }
}

/** @internal */
final class SetFormValidator implements FormValidatorInterface
{
    /** @var array<string, mixed> */
    public array $values = [];

    public function validate(array $schema, array $values): array
    {
        $this->values = $values;

        return ['name' => 'checked'];
    }
}

/** @internal */
final class SetFormOtherTypeForm extends AbstractForm
{
    public function __construct(stdClass $service)
    {
        parent::__construct(new SetFormValidator());
    }

    public function schema(): array
    {
        return [];
    }
}

/** @internal */
final class SetFormUntypedForm extends AbstractForm
{
    /** @param mixed $anything */
    public function __construct($anything)
    {
        parent::__construct(new SetFormValidator());
    }

    public function schema(): array
    {
        return [];
    }
}

/** @internal */
final class SetFormUnionForm extends AbstractForm
{
    public readonly FormValidatorInterface $given;

    public function __construct(FormValidatorInterface|stdClass $validator)
    {
        $this->given = $validator instanceof FormValidatorInterface ? $validator : new SetFormValidator();
        parent::__construct($this->given);
    }

    public function schema(): array
    {
        return [];
    }
}

/** @internal */
final class SetFormOptionalValidatorForm extends AbstractForm
{
    public function __construct(public readonly ?FormValidatorInterface $given = null)
    {
        parent::__construct($this->given ?? new SetFormValidator());
    }

    public function schema(): array
    {
        return [];
    }
}
