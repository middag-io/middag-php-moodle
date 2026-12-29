<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use Rector\CodeQuality\Rector\Catch_\ThrowWithPreviousExceptionRector;
use Rector\CodeQuality\Rector\ClassConstFetch\VariableConstFetchToClassConstFetchRector;
use Rector\CodingStyle\Rector\ArrowFunction\ArrowFunctionDelegatingCallToFirstClassCallableRector;
use Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector;
use Rector\CodingStyle\Rector\Stmt\NewlineAfterStatementRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Assign\RemoveUnusedVariableAssignRector;
use Rector\DeadCode\Rector\Cast\RecastingRemovalRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveNullTagValueNodeRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedConstructorParamRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPrivateMethodParameterRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPrivateMethodRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPublicMethodParameterRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessParamTagRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessReturnTagRector;
use Rector\DeadCode\Rector\Property\RemoveUnusedPrivatePropertyRector;
use Rector\DeadCode\Rector\Property\RemoveUselessVarTagRector;
use Rector\Php55\Rector\FuncCall\GetCalledClassToStaticClassRector;
use Rector\Php73\Rector\FuncCall\RegexDashEscapeRector;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;
use Rector\PHPUnit\Set\PHPUnitSetList;
use Rector\Privatization\Rector\ClassMethod\PrivatizeFinalClassMethodRector;
use Rector\Privatization\Rector\Property\PrivatizeFinalClassPropertyRector;
use Rector\Set\ValueObject\LevelSetList;
use Rector\Set\ValueObject\SetList;

$cacheDir = __DIR__ . '/.cache';
if (!is_dir($cacheDir) && (!mkdir($cacheDir, 0755, true) && !is_dir($cacheDir))) {
    throw new RuntimeException(sprintf('Directory "%s" was not created', $cacheDir));
}

return RectorConfig::configure()
    ->withCache(__DIR__ . '/.cache/rector')
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->withRootFiles()
    ->withImportNames(removeUnusedImports: false)
    ->withIndent()
    ->withSets([
        LevelSetList::UP_TO_PHP_83,
        SetList::CODE_QUALITY,
        SetList::CODING_STYLE,
        SetList::DEAD_CODE,
        // SetList::NAMING, EARLY_RETURN and INSTANCEOF are not listed: rector 2.9
        // removes those constants (2.8 shipped NAMING as an empty set).
        SetList::PRIVATIZATION,
        SetList::TYPE_DECLARATION,
        PHPUnitSetList::COMPOSER_BASED,
    ])
    ->withSkip([
        // The task throws a reference to the log in place of the exception: Moodle
        // writes what it receives, so the exception must not travel along.
        ThrowWithPreviousExceptionRector::class => [__DIR__ . '/src/Bus/AbstractRecurringCommandTask.php'],
        // PHPStan symbol stubs (scanFiles) are not real code — leave them as-is.
        __DIR__ . '/tests/phpstan',
        ArrayToFirstClassCallableRector::class,
        ArrowFunctionDelegatingCallToFirstClassCallableRector::class,
        FunctionFirstClassCallableRector::class,
        RecastingRemovalRector::class,
        GetCalledClassToStaticClassRector::class,
        NewlineAfterStatementRector::class,
        RegexDashEscapeRector::class,
        RemoveEmptyClassMethodRector::class,
        RemoveNullTagValueNodeRector::class,
        RemoveUnusedConstructorParamRector::class,
        RemoveUnusedPrivateMethodParameterRector::class,
        RemoveUnusedPrivateMethodRector::class,
        RemoveUnusedPrivatePropertyRector::class,
        RemoveUnusedPublicMethodParameterRector::class,
        RemoveUnusedVariableAssignRector::class,
        RemoveUselessParamTagRector::class,
        RemoveUselessReturnTagRector::class,
        RemoveUselessVarTagRector::class,
        VariableConstFetchToClassConstFetchRector::class,
        // The class above these tests is in the source of middag-io/framework, which
        // a normal installation does not have: Rector does not see what they override.
        PrivatizeFinalClassMethodRector::class => [__DIR__ . '/tests/Cases'],
        // The entities keep their properties protected: AbstractMoodleEntity reads
        // and writes them by name, and a subclass's own properties are part of the
        // entity's shape. Final does not make them private.
        PrivatizeFinalClassPropertyRector::class => [
            __DIR__ . '/src/Domain/Completion/Completion.php',
            __DIR__ . '/src/Domain/Completion/CourseCompletion.php',
            __DIR__ . '/src/Domain/Context/Context.php',
            __DIR__ . '/src/Domain/Course/Category.php',
            __DIR__ . '/src/Domain/Course/Course.php',
            __DIR__ . '/src/Domain/Course/CourseModule.php',
            __DIR__ . '/src/Domain/Enrolment/Enrol.php',
            __DIR__ . '/src/Domain/Enrolment/UserEnrolment.php',
            __DIR__ . '/src/Domain/File/StoredFile.php',
            __DIR__ . '/src/Domain/Grade/Grade.php',
            __DIR__ . '/src/Domain/Grade/GradeItem.php',
            __DIR__ . '/src/Domain/Group/Cohort.php',
            __DIR__ . '/src/Domain/Group/Group.php',
            __DIR__ . '/src/Domain/Role/Role.php',
            __DIR__ . '/src/Domain/Role/RoleAssignment.php',
            __DIR__ . '/src/Domain/User/User.php',
            __DIR__ . '/src/Domain/User/UserProfileField.php',
            __DIR__ . '/tests/Domain/MoodleEntitiesAreFinalTest.php',
        ],
    ]);
