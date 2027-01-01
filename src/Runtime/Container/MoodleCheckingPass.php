<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime\Container;

use Middag\Framework\Bus\DependencyInjection\RecurringCommandPass;
use Middag\Framework\Bus\Schedule\RecurringCommandCatalog;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\StartErrors;
use Middag\Framework\Kernel\Version\LibraryVersionNoticeInterface;
use Middag\Framework\Kernel\Version\NullLibraryVersionNotice;
use Middag\Moodle\Bus\RecurringCommandRules;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Runtime\MoodleLibraryVersionNotice;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The checking pass of the Moodle bootstrap.
 *
 * It runs at priority 5: after the framework's {@see RecurringCommandPass} (10),
 * so a module pass that tagged a recurring command has run, and before
 * Symfony's `AddScheduleMessengerPass` (0). It fails the cold build, in
 * development and in CI and before any install, for:
 *
 * - a recurring command that Moodle's cron cannot express: the same rules as
 *   `ScheduledTaskProjection::row()`, read over the attribute so `transports`
 *   is seen too;
 * - a `scheduler.task` tag (`#[AsCronTask]`, `#[AsPeriodicTask]`): no process
 *   consumes `scheduler_<name>` on Moodle, so the task would never run.
 *
 * @internal registered by MoodleBootstrap::configure()
 */
final class MoodleCheckingPass implements CompilerPassInterface
{
    public const int PRIORITY = 5;

    public function process(ContainerBuilder $container): void
    {
        // The framework defines it at 10, after the pass that tags the others;
        // RecurringCommandCli reads it from a script.
        if ($container->hasDefinition(RecurringCommandPass::RUN_COMMAND_ID)) {
            $container->getDefinition(RecurringCommandPass::RUN_COMMAND_ID)->clearTag(HostVisibilityPass::HOST_ENTRY_TAG)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        }

        // With the passes of the framework every error is told at once, at the
        // end of the compile, and not the first one only.
        $errors = StartErrors::of($container);

        foreach ([$this->checkRecurringCommands(...), $this->refuseSchedulerTasks(...), $this->refuseNullVersionNotice(...)] as $check) {
            try {
                $check($container, $errors);
            } catch (MoodleConfigurationException $exception) {
                $errors->add($exception);
            }
        }

        $errors->settle();
    }

    /**
     * A host reports library version mismatches to its administrators: the
     * framework's null notice would keep them in the log only.
     */
    private function refuseNullVersionNotice(ContainerBuilder $container): void
    {
        if (!$container->has(LibraryVersionNoticeInterface::class)) {
            return;
        }

        $class = $container->findDefinition(LibraryVersionNoticeInterface::class)->getClass();

        if ($class !== null && is_a($class, NullLibraryVersionNotice::class, true)) {
            throw new MoodleConfigurationException(sprintf(
                'The container binds %s to %s. A Moodle plugin reports library version mismatches through %s, which MoodleBootstrap::configure() binds.',
                LibraryVersionNoticeInterface::class,
                NullLibraryVersionNotice::class,
                MoodleLibraryVersionNotice::class,
            ));
        }
    }

    private function checkRecurringCommands(ContainerBuilder $container, StartErrors $errors): void
    {
        // The framework's compile-time reader: it fails when this pass would
        // read the catalog before RecurringCommandPass wrote it.
        $classes = array_unique(array_map(
            static fn (RecurringCommandDeclaration $declaration): string => $declaration->commandClass,
            RecurringCommandCatalog::declarationsFrom($container),
        ));

        foreach ($classes as $class) {
            if (!class_exists($class)) {
                continue;
            }

            // One task class, one schedule: attributeOf() refuses none and more than one.
            $errors->attempt(static fn (): array => RecurringCommandRules::fields($class, RecurringCommandRules::attributeOf($class)));
        }
    }

    private function refuseSchedulerTasks(ContainerBuilder $container): void
    {
        $tasks = array_keys($container->findTaggedServiceIds('scheduler.task'));

        if ($tasks === []) {
            return;
        }

        // The error is told at the end of the compile: Symfony's own pass, which reads the tag, must not stop it first.
        foreach ($tasks as $id) {
            $container->getDefinition($id)->clearTag('scheduler.task');
        }

        throw new MoodleConfigurationException(sprintf(
            'The container holds the "scheduler.task" tag on [%s]. No process consumes a Symfony scheduler on Moodle, so #[AsCronTask] and #[AsPeriodicTask] would never run: declare the schedule with #[RecurringCommand] and list its task class in db/tasks.php.',
            implode(', ', $tasks),
        ));
    }
}
