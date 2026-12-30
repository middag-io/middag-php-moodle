<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Form;

use Middag\Framework\Form\AbstractForm;
use Middag\Framework\Form\Contract\FormValidatorInterface;
use Middag\Framework\Form\FieldFactory;
use Middag\Framework\Http\ArgumentResolver\FormValueResolver;
use Middag\Moodle\Form\DraftFileFormResolver;
use Middag\Moodle\Form\DraftFileValueMapper;
use Middag\Ui\Form\FileValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use stored_file;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * What the form receives for the file field of Moodle. The same form is sent to
 * a real Moodle in `tests/Integration/FileOfAFormTest`.
 *
 * @internal
 */
#[CoversClass(DraftFileFormResolver::class)]
#[CoversClass(DraftFileValueMapper::class)]
final class DraftFileFormResolverTest extends TestCase
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = $GLOBALS['USER'] ?? null;
        $GLOBALS['USER'] = (object) ['id' => 7];
        // Another test of the process may have left them.
        unset($GLOBALS['__middag_test_area_files'], $GLOBALS['__middag_test_area_files_calls']);
    }

    protected function tearDown(): void
    {
        $GLOBALS['USER'] = $this->before;
        unset($GLOBALS['__middag_test_area_files'], $GLOBALS['__middag_test_area_files_calls']);
    }

    #[Test]
    public function theNumberOfAnAreaBecomesTheLastFileThatWasChosen(): void
    {
        $GLOBALS['__middag_test_area_files'] = [$this->file(91, 'old.pdf'), $this->file(93, 'new.pdf'), $this->file(92, 'middle.pdf')];

        $values = $this->send(['title' => 'A', 'paper' => '424242', 'other' => '424242']);

        self::assertInstanceOf(FileValue::class, $values['paper']);
        self::assertSame('new.pdf', $values['paper']->name);
        self::assertSame(['A', '424242'], [$values['title'], $values['other']], 'only the file field changes');
    }

    #[Test]
    public function anEmptyAreaIsNoFile(): void
    {
        $GLOBALS['__middag_test_area_files'] = [];

        self::assertNull($this->send(['paper' => '424242'])['paper']);
    }

    #[Test]
    public function whatIsNotTheNumberOfAnAreaStaysAsItWasSent(): void
    {
        $GLOBALS['__middag_test_area_files'] = [$this->file(91, 'old.pdf')];

        foreach (['abc', '-1', '01', '99999999999999999999', ['uploadToken' => '424242']] as $sent) {
            self::assertSame($sent, $this->send(['paper' => $sent])['paper']);
        }
    }

    #[Test]
    public function aPageThatOnlyShowsTheFormAndAnotherArgumentPassAsTheyAre(): void
    {
        $GLOBALS['__middag_test_area_files'] = [$this->file(91, 'old.pdf')];

        self::assertSame([], $this->send(['paper' => '424242'], 'GET'));
        self::assertSame([], [...$this->resolver($this->form())->resolve(Request::create('/', 'POST'), new ArgumentMetadata('other', stdClass::class, false, false, null))]);
        self::assertArrayNotHasKey('__middag_test_area_files_calls', $GLOBALS);
    }

    #[Test]
    public function theRestOfTheRequestIsTheSameInTheCopy(): void
    {
        $GLOBALS['__middag_test_area_files'] = [$this->file(91, 'old.pdf')];
        $body = '{"title":"A","paper":"424242","list":[1,{"a":null}]}';
        $request = Request::create('/save?tab=2', 'PATCH', [], ['c' => '1'], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ONE' => 'yes'], $body);
        $request->attributes->add(['_route' => 'save', 'id' => 5]);
        $form = $this->form();
        $inner = new class implements ValueResolverInterface {
            public ?Request $received = null;

            public function resolve(Request $request, ArgumentMetadata $argument): iterable
            {
                $this->received = $request;

                return [];
            }
        };

        (new DraftFileFormResolver($inner, new ServiceLocator([$form::class => static fn (): AbstractForm => $form])))->resolve($request, new ArgumentMetadata('form', $form::class, false, false, null));

        $copy = $inner->received;
        self::assertInstanceOf(Request::class, $copy);
        self::assertNotSame($request, $copy);
        $sent = $copy->getPayload()->all();
        self::assertInstanceOf(FileValue::class, $sent['paper']);
        self::assertSame(['title' => 'A', 'list' => [1, ['a' => null]]], array_diff_key($sent, ['paper' => 0]));
        self::assertSame(['_route' => 'save', 'id' => 5], $copy->attributes->all());
        self::assertSame([$body, 'PATCH', '/save?tab=2', '2', '1', 'yes', 'json'], [$copy->getContent(), $copy->getMethod(), $copy->getRequestUri(), $copy->query->get('tab'), $copy->cookies->get('c'), $copy->headers->get('X-One'), $copy->getContentTypeFormat()]);
        self::assertSame('424242', $request->getPayload()->get('paper'), 'the request of the page does not change');
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function send(array $fields, string $method = 'POST'): array
    {
        $form = $this->form();
        [$resolved] = [...$this->resolver($form)->resolve(Request::create('/', $method, $fields), new ArgumentMetadata('form', $form::class, false, false, null))];
        self::assertSame($form, $resolved);

        return $form->state()->values();
    }

    private function resolver(AbstractForm $form): DraftFileFormResolver
    {
        $forms = new ServiceLocator([$form::class => static fn (): AbstractForm => $form]);

        return new DraftFileFormResolver(new FormValueResolver($forms), $forms);
    }

    private function form(): AbstractForm
    {
        return new class($this->createStub(FormValidatorInterface::class)) extends AbstractForm {
            public function schema(): array
            {
                return [FieldFactory::text('title'), FieldFactory::file('paper'), FieldFactory::text('other')];
            }
        };
    }

    private function file(int $id, string $name): stored_file
    {
        return new stored_file(['id' => $id, 'component' => 'user', 'filearea' => 'draft', 'itemid' => 424242, 'filename' => $name, 'filesize' => 10, 'mimetype' => 'application/pdf']);
    }
}
