<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Domain;

use Middag\Moodle\Domain\AbstractMoodleEntity;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/**
 * The entities are concrete classes with no subclass, so they are final, like
 * every other concrete @api class. The base still reads and writes their
 * protected properties: hydration does not need them open.
 *
 * @internal
 */
#[CoversNothing]
final class MoodleEntitiesAreFinalTest extends TestCase
{
    #[Test]
    public function everyEntityIsFinal(): void
    {
        $open = [];
        $entities = 0;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src/Domain'));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }

            $code = (string) file_get_contents($file->getPathname());

            if (1 !== preg_match('/^namespace ([^;]+);/m', $code, $namespace) || 1 !== preg_match('/^(?:final |readonly |abstract )*class (\w+) extends AbstractMoodleEntity\b/m', $code, $class)) {
                continue;
            }

            ++$entities;
            $reflection = new ReflectionClass($namespace[1] . '\\' . $class[1]);

            if (!$reflection->isFinal()) {
                $open[] = $reflection->getName();
            }
        }

        self::assertGreaterThan(0, $entities, 'no entity found: the scan is broken');
        self::assertSame([], $open);
    }

    #[Test]
    public function theBaseHydratesTheProtectedPropertiesOfAFinalEntity(): void
    {
        $entity = HydrationProbe::fromRecord(['id' => 7, 'name' => 'probe']);

        self::assertSame(7, $entity->id);
        self::assertSame('probe', $entity->name);
        self::assertSame('probe', $entity->toRecord()->name);
    }
}

/**
 * @internal
 */
final class HydrationProbe extends AbstractMoodleEntity
{
    protected string $name = '';

    public static function getTable(): string
    {
        return 'probe';
    }
}
