<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Security;

use core\context;
use core\context\block;
use core\context\course;
use core\context\coursecat;
use core\context\module;
use core\context\system;
use core\context\user;
use Middag\Framework\Http\Auth\CapabilityRequirement;
use Middag\Framework\Http\Auth\RequirementScope;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\Contract\CapabilityDefinitionInterface;
use Middag\Moodle\Domain\Context\Enum\ContextLevel;
use Middag\Moodle\Support\CapabilitySupport;
use moodle_exception;
use ReflectionClass;
use stdClass;

/**
 * The capability strategy of the access gate on Moodle.
 *
 * It maps the requirement's domain key through the product's
 * {@see MoodleCapabilityMap}, resolves the scope with the framework's one rule
 * (`CapabilityRequirement::scope()`) and asks Moodle's `has_capability()` for
 * the session user. Whatever it cannot evaluate is denied and never thrown: a
 * null scope, a level that is not a Moodle context level, a course, module,
 * category, block or user that does not exist, a key the map does not know and
 * a mapped capability that the site does not define. A site administrator
 * passes a capability that exists, as `has_capability()` decides.
 *
 * @api
 */
final readonly class MoodleCapabilityChecker implements CapabilityCheckerInterface
{
    public function __construct(
        private MoodleCapabilityMap $map,
    ) {}

    public function isGranted(CapabilityRequirement $requirement): bool
    {
        $definition = $requirement->definition ?? $this->definitionOf($requirement);
        $key = $requirement->key() ?? $definition?->capabilityReference()->key;

        if ($key === null) {
            return false;
        }

        $capability = $this->map->capabilityFor($key);

        if ($capability === null || !get_capability_info($capability) instanceof stdClass) {
            return false;
        }

        $context = $this->contextOf($requirement->scope($definition));

        if (!$context instanceof context) {
            return false;
        }

        return CapabilitySupport::has($capability, $context) === true;
    }

    /**
     * The definition of a requirement that names only its class, built when the
     * class needs no constructor argument; null otherwise.
     */
    private function definitionOf(CapabilityRequirement $requirement): ?CapabilityDefinitionInterface
    {
        $class = $requirement->definitionClass;

        if ($class === null) {
            return null;
        }

        $reflection = new ReflectionClass($class);

        if (!$reflection->isInstantiable() || ($reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0) > 0) {
            return null;
        }

        return $reflection->newInstance();
    }

    private function contextOf(?RequirementScope $scope): ?context
    {
        $level = ContextLevel::fromString($scope?->context);

        if (!$scope instanceof RequirementScope || !$level instanceof ContextLevel) {
            return null;
        }

        try {
            return match ($level) {
                ContextLevel::System => system::instance(),
                ContextLevel::Coursecat => coursecat::instance($scope->instanceId),
                ContextLevel::Course => course::instance($scope->instanceId),
                ContextLevel::Module => module::instance($scope->instanceId),
                ContextLevel::Block => block::instance($scope->instanceId),
                ContextLevel::User => user::instance($scope->instanceId),
            };
        } catch (moodle_exception) {
            // No such course, module, category, block or user
            // (dml_missing_record_exception), or no context for it.
            return null;
        }
    }
}
