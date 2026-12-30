<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Form;

use Middag\Framework\Form\Schema\SchemaFields;
use Middag\Framework\Http\ArgumentResolver\FormValueResolver;
use Middag\Ui\Form\Contract\FormInterface;
use Middag\Ui\Form\FileValue;
use Middag\Ui\Shared\Enum\FieldType;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * The file of a standard form of Moodle, for the form that a controller asks for.
 *
 * Moodle's file field sends the number of a draft area of the person, and sends
 * one also when nobody chose a file. Here the number becomes the file that is in
 * the area, or no file, and then {@see FormValueResolver} goes on. An area of
 * somebody else has nothing for this person, so it is no file too. What is not
 * the number of an area stays as it was sent, and the form refuses it.
 *
 * @internal
 */
final readonly class DraftFileFormResolver implements ValueResolverInterface
{
    /**
     * @param ContainerInterface $forms the forms by class, a new one each time
     */
    public function __construct(
        private ValueResolverInterface $inner,
        private ContainerInterface $forms,
        private DraftFileValueMapper $files = new DraftFileValueMapper(),
    ) {}

    /**
     * @return iterable<mixed>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $type = $argument->getType();

        if ($type === null || $argument->isVariadic() || $request->isMethodSafe() || !is_a($type, FormInterface::class, true) || !$this->forms->has($type)) {
            return $this->inner->resolve($request, $argument);
        }

        $form = $this->forms->get($type);
        $sent = $request->getPayload()->all();
        $files = $form instanceof FormInterface ? $this->filesOf($form, $sent) : [];

        if ($files !== []) {
            $request = clone $request;
            $request->request = new InputBag(array_replace($sent, $files));
        }

        return $this->inner->resolve($request, $argument);
    }

    /**
     * @param array<string, mixed> $sent
     *
     * @return array<string, null|FileValue>
     */
    private function filesOf(FormInterface $form, array $sent): array
    {
        $files = [];

        foreach (SchemaFields::flatten($form->schema()) as $field) {
            $definition = $field->toDefinition();
            $area = $definition->type === FieldType::File ? DraftFileValueMapper::parseToken($sent[$definition->name] ?? null) : null;

            if ($area !== null) {
                $files[$definition->name] = $this->files->newestOf($area);
            }
        }

        return $files;
    }
}
