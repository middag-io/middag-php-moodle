<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use Middag\Framework\Bus\Attribute\RecurringCommand;
use Middag\Moodle\Bus\AbstractRecurringCommandTask;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use ReflectionClass;

/**
 * Defines a command class and its scheduled task on the fly, so a test states
 * the `#[RecurringCommand]` arguments it wants to see refused or accepted.
 *
 * @internal
 */
final class RecurringFixture
{
    private static int $counter = 0;

    /**
     * A command class that carries one attribute per argument list, such as
     * `"cron: '* * * * *', jitter: 5"`.
     *
     * @return class-string
     */
    public static function command(string ...$attributes): string
    {
        $name = 'DynamicRecurring' . ++self::$counter;
        $declared = implode("\n", array_map(static fn (string $arguments): string => '#[\\' . RecurringCommand::class . '(' . $arguments . ')]', $attributes));

        eval(<<<PHP
            namespace Middag\\Moodle\\Tests\\Bus\\Dynamic;

            {$declared}
            final readonly class {$name} implements \\Middag\\Framework\\Bus\\Contract\\CommandInterface
            {
                public function toPayload(): array { return []; }

                public static function fromPayload(array \$payload): static { return new self(); }
            }
            PHP);

        /** @var class-string $class */
        $class = 'Middag\Moodle\Tests\Bus\Dynamic\\' . $name;

        return $class;
    }

    /**
     * The scheduled task of a new command class.
     *
     * @return class-string<AbstractRecurringCommandTask>
     */
    public static function task(string ...$attributes): string
    {
        $command = self::command(...$attributes);
        $name = 'Task' . (new ReflectionClass($command))->getShortName();
        $kernel = '\\' . PluginAKernel::class;

        eval(<<<PHP
            namespace Middag\\Moodle\\Tests\\Bus\\Dynamic;

            final class {$name} extends \\Middag\\Moodle\\Bus\\AbstractRecurringCommandTask
            {
                public function get_name(): string { return 'dynamic'; }

                public static function commandClass(): string { return \\{$command}::class; }

                protected static function kernelClass(): string { return {$kernel}::class; }
            }
            PHP);

        /** @var class-string<AbstractRecurringCommandTask> $class */
        $class = 'Middag\Moodle\Tests\Bus\Dynamic\\' . $name;

        return $class;
    }
}
