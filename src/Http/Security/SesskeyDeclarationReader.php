<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Security;

use Closure;
use LogicException;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Security\Attribute\Sesskey;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads `#[Sesskey]` for the action of a request, with the path rule of
 * `#[Auth(login: false)]`.
 *
 * `#[Sesskey]` and `#[Sesskey(require: true)]` count wherever they stand on the
 * path of the action: the executed method, its prototypes, the concrete class,
 * its ancestors and the traits of all of them. `#[Sesskey(require: false)]` is
 * an opt-out and counts only in the body of the concrete controller class: on
 * the executed method, where it wins outright, or on the class, where it
 * yields to any declaration of the action that requires the check. An opt-out
 * on an ancestor, in a trait or on an inherited method is ignored.
 *
 * `#[Sesskey]` anywhere on a controller that does not extend the adapter's
 * {@see AbstractController} throws a `LogicException` that names the
 * controller and the action, so one attribute never means two things.
 *
 * @internal
 */
final class SesskeyDeclarationReader
{
    /**
     * Whether the action of `$request` opted out of the sesskey check.
     *
     * @throws LogicException when `#[Sesskey]` is declared outside the adapter base
     */
    public function optsOut(Request $request): bool
    {
        $action = $this->actionOf($request->attributes->get('_controller'));

        return $action !== null && $this->optsOutFor($action[0], $action[1]);
    }

    /**
     * @param class-string $class
     *
     * @throws LogicException when `#[Sesskey]` is declared outside the adapter base
     */
    public function optsOutFor(string $class, string $method): bool
    {
        $concrete = new ReflectionClass($class);

        if (!$concrete->hasMethod($method)) {
            return false;
        }

        $executed = $concrete->getMethod($method);
        $declarations = $this->declarations($concrete, $executed);

        if ($declarations === []) {
            return false;
        }

        if (!$concrete->isSubclassOf(AbstractController::class)) {
            throw new LogicException(sprintf(
                '#[Sesskey] is declared for %s::%s(), which does not extend %s; use #[Csrf] on other controllers.',
                $class,
                $method,
                AbstractController::class,
            ));
        }

        $own = $this->declaredInBody($concrete, $executed) ? $this->attribute($executed) : null;

        if ($own instanceof Sesskey) {
            return !$own->require;
        }

        $classOwn = $this->attribute($concrete);

        if (!$classOwn instanceof Sesskey || $classOwn->require) {
            return false;
        }

        foreach ($declarations as [$where, $declaration]) {
            if ($where !== $concrete->getName() && $declaration->require) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every `#[Sesskey]` on the path of the action, with where it stands.
     *
     * @param ReflectionClass<object> $concrete
     *
     * @return list<array{0: string, 1: Sesskey}>
     */
    private function declarations(ReflectionClass $concrete, ReflectionMethod $executed): array
    {
        $found = [];
        $name = $executed->getName();

        foreach ($this->path($concrete) as $class) {
            $attribute = $this->attribute($class);

            if ($attribute instanceof Sesskey) {
                $found[] = [$class->getName(), $attribute];
            }

            if ($class->hasMethod($name)) {
                $method = $class->getMethod($name);
                $attribute = $this->attribute($method);

                if ($attribute instanceof Sesskey) {
                    $found[] = [$class->getName() . '::' . $name, $attribute];
                }
            }
        }

        return $found;
    }

    /**
     * The concrete class, its ancestors, their interfaces and the traits of all of them.
     *
     * @param ReflectionClass<object> $concrete
     *
     * @return list<ReflectionClass<object>>
     */
    private function path(ReflectionClass $concrete): array
    {
        $path = [];

        for ($class = $concrete; $class instanceof ReflectionClass; $class = $class->getParentClass() ?: null) {
            $path[] = $class;
            array_push($path, ...self::traits($class));
        }

        foreach ($concrete->getInterfaces() as $interface) {
            $path[] = $interface;
        }

        return $path;
    }

    /**
     * @param ReflectionClass<object> $class
     *
     * @return list<ReflectionClass<object>>
     */
    private static function traits(ReflectionClass $class): array
    {
        $traits = [];

        foreach ($class->getTraits() as $trait) {
            $traits[] = $trait;
            array_push($traits, ...self::traits($trait));
        }

        return $traits;
    }

    /**
     * Whether the concrete class itself declares the method: not inherited,
     * not imported from a trait.
     *
     * @param ReflectionClass<object> $concrete
     */
    private function declaredInBody(ReflectionClass $concrete, ReflectionMethod $method): bool
    {
        if ($method->getDeclaringClass()->getName() !== $concrete->getName()) {
            return false;
        }

        foreach (self::traits($concrete) as $trait) {
            if (!$trait->hasMethod($method->getName())) {
                continue;
            }

            $imported = $trait->getMethod($method->getName());

            if ($imported->getFileName() === $method->getFileName() && $imported->getStartLine() === $method->getStartLine()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param ReflectionClass<object>|ReflectionMethod $reflector
     */
    private function attribute(ReflectionClass|ReflectionMethod $reflector): ?Sesskey
    {
        $attributes = $reflector->getAttributes(Sesskey::class);

        return $attributes === [] ? null : $attributes[0]->newInstance();
    }

    /**
     * The class and method of a `_controller` value, or null for a closure.
     *
     * @return null|array{0: class-string, 1: string}
     */
    private function actionOf(mixed $controller): ?array
    {
        if (\is_array($controller) && \count($controller) === 2 && \is_string($controller[1])) {
            $class = \is_object($controller[0]) ? $controller[0]::class : $controller[0];

            return \is_string($class) && class_exists($class) ? [$class, $controller[1]] : null;
        }

        if (\is_string($controller) && str_contains($controller, '::')) {
            [$class, $method] = explode('::', $controller, 2);

            return class_exists($class) ? [$class, $method] : null;
        }

        if (\is_string($controller) && class_exists($controller)) {
            return [$controller, '__invoke'];
        }

        if (\is_object($controller) && !$controller instanceof Closure) {
            return [$controller::class, '__invoke'];
        }

        return null;
    }
}
