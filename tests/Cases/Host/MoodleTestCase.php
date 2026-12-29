<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

use LogicException;
use Middag\Framework\Tests\Cases\CaseTestCase;
use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\TemporaryProject;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** A case, with a copy of the application of its set inside the plugin, and a site where nothing of another case is left. */
abstract class MoodleTestCase extends CaseTestCase
{
    protected TemporaryProject $project;

    protected function setUp(): void
    {
        Site::clean();
        Composition::$adjust = $this->adjust(...);
        $this->project = TemporaryProject::from(static::application());
    }

    protected function tearDown(): void
    {
        Site::clean();
        $this->project->remove();
    }

    /**
     * The folder of the application of the set: the one of Moodle, when it is another
     * one here, or the one of the framework, or the one that has only the ports.
     */
    protected static function application(): string
    {
        $set = str_replace('-', '', ucwords(static::set(), '-'));

        foreach ([dirname(__DIR__) . "/{$set}/App", FrameworkCases::folder() . "/{$set}/App"] as $folder) {
            if (is_dir($folder)) {
                return $folder;
            }
        }

        return __DIR__ . '/App';
    }

    /** What the plugin of this set binds in another way. */
    protected function adjust(ContainerBuilder $builder, string $projectDir): void {}

    /**
     * What the test of the framework says of these cases of the same set. The answer
     * is of the same code, with a host or with none.
     *
     * @return array<string, Known>
     */
    protected static function ofTheFramework(string ...$ids): array
    {
        /** @var class-string<CaseTestCase> $test */
        $test = str_replace('Middag\Moodle\\', 'Middag\Framework\\', static::class);
        $known = $test::lists()['known'];

        return array_combine($ids, array_map(static fn (string $id): Known => $known[$id] ?? throw new LogicException("{$test} says nothing of {$id}."), $ids));
    }
}
