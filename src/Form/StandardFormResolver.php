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
use Middag\Ui\Shared\Enum\FieldType;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * What a standard form of Moodle sends, for the form that a controller asks for.
 *
 * Some fields of Moodle do not send the value that a form of the framework
 * reads. Here they do, and then {@see FormValueResolver} goes on. What does not
 * have the shape of the field stays as it was sent, and the form refuses it.
 *
 * - **A file** is the number of a draft area of the person, also when nobody
 *   chose a file. It becomes the file that is in the area, or no file. An area of
 *   somebody else has nothing for this person, so it is no file too.
 * - **A date, a date with its time and a duration** come in more than one box
 *   ({@see TimeBoxes}). The box that enables a field that may stay empty is part
 *   of it: with that box off, the browser does not send the others.
 *
 * @internal
 */
final readonly class StandardFormResolver implements ValueResolverInterface
{
    /** The name of a form that {@see MformRenderer} drew. Moodle sends it with the values, after `_qf__`. */
    public const string FORM = 'middag_form';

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

        try {
            $sent = $request->getPayload()->all();
        } catch (JsonException) {
            // The resolver of the framework reads the body again, and says why it is refused.
            return $this->inner->resolve($request, $argument);
        }

        $form = $this->forms->get($type);
        $values = $form instanceof FormInterface ? $this->valuesOf($form, $sent) : [];

        if ($values !== []) {
            $request = $request->duplicate(request: array_replace($sent, $values));
        }

        return $this->inner->resolve($request, $argument);
    }

    /**
     * @param array<string, mixed> $sent
     *
     * @return array<string, mixed>
     */
    private function valuesOf(FormInterface $form, array $sent): array
    {
        $values = [];
        $isOurs = isset($sent['_qf__' . self::FORM]);

        foreach (SchemaFields::flatten($form->schema()) as $field) {
            $definition = $field->toDefinition();
            $name = $definition->name;
            $boxes = $sent[$name] ?? null;

            if ($definition->type === FieldType::File) {
                $area = DraftFileValueMapper::parseToken($boxes);

                if ($area !== null) {
                    $values[$name] = $this->files->newestOf($area);
                }

                continue;
            }

            if (!TimeBoxes::has($definition->type)) {
                continue;
            }

            if ($isOurs && !$definition->constraints->required && ($boxes === null || (is_array($boxes) && !isset($boxes['enabled'])))) {
                $values[$name] = null;
            } elseif (is_array($boxes)) {
                $values[$name] = TimeBoxes::read($definition->type, $boxes);
            }
        }

        return $values;
    }
}
