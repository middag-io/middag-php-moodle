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
use Middag\Moodle\Form\DraftFileValueMapper;
use Middag\Moodle\Form\StandardFormResolver;
use Middag\Ui\Form\FileValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;
use stored_file;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Throwable;

/**
 * What the form receives for the file field of Moodle. The same form is sent to
 * a real Moodle in `tests/Integration/FileOfAFormTest`.
 *
 * @internal
 */
#[CoversClass(StandardFormResolver::class)]
#[CoversClass(DraftFileValueMapper::class)]
final class StandardFormResolverTest extends TestCase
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

        (new StandardFormResolver($inner, new ServiceLocator([$form::class => static fn (): AbstractForm => $form])))->resolve($request, new ArgumentMetadata('form', $form::class, false, false, null));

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
     * @param class-string<Throwable> $refusal
     */
    #[Test]
    #[TestWith(['application/xml', '<order/>', UnsupportedMediaTypeHttpException::class])]
    #[TestWith(['application/json', '{"a":', JsonException::class])]
    public function theFrameworkSaysWhyABodyIsRefused(string $type, string $body, string $refusal): void
    {
        $form = $this->form();
        $request = Request::create('/', 'POST', server: ['CONTENT_TYPE' => $type], content: $body);

        $this->expectException($refusal);

        iterator_to_array($this->resolver($form)->resolve($request, new ArgumentMetadata('form', $form::class, false, false, null)));
    }

    #[Test]
    public function theBoxThatTurnsAFieldOfTimeOffEmptiesIt(): void
    {
        $day = ['day' => '9', 'month' => '3', 'year' => '2027'];
        $ours = ['_qf__middag_form' => '1'];

        self::assertSame(['2027-03-09', '2027-03-09'], $this->days(['since' => $day + ['enabled' => '1'], 'born' => $day] + $ours));
        self::assertSame([null, '2027-03-09'], $this->days(['since' => $day, 'born' => $day] + $ours), 'the page has no JavaScript, so the browser sends the boxes');
        self::assertSame([null, 'absent'], $this->days($ours), 'the browser does not send the boxes that are off');
        self::assertSame(['absent', 'absent'], $this->days([]), 'who sends no form of Moodle leaves the field as it is');
        self::assertSame(['2027-03-09', '2027-03-09'], $this->days(['since' => $day, 'born' => $day]), 'a form of the plugin itself has no such box');
        self::assertSame(['2027-03-09', 'x'], $this->days(['since' => '2027-03-09', 'born' => 'x'] + $ours), 'one value stays as it was sent');
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return list<mixed> the date that may stay empty, and the one that is required
     */
    private function days(array $fields): array
    {
        $values = $this->send($fields);

        return [array_key_exists('since', $values) ? $values['since'] : 'absent', array_key_exists('born', $values) ? $values['born'] : 'absent'];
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

    private function resolver(AbstractForm $form): StandardFormResolver
    {
        $forms = new ServiceLocator([$form::class => static fn (): AbstractForm => $form]);

        return new StandardFormResolver(new FormValueResolver($forms), $forms);
    }

    private function form(): AbstractForm
    {
        return new class($this->createStub(FormValidatorInterface::class)) extends AbstractForm {
            public function schema(): array
            {
                return [FieldFactory::text('title'), FieldFactory::file('paper'), FieldFactory::text('other'), FieldFactory::date('since'), FieldFactory::date('born')->required()];
            }
        };
    }

    private function file(int $id, string $name): stored_file
    {
        return new stored_file(['id' => $id, 'component' => 'user', 'filearea' => 'draft', 'itemid' => 424242, 'filename' => $name, 'filesize' => 10, 'mimetype' => 'application/pdf']);
    }
}
