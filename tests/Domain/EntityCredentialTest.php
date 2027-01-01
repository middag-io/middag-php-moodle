<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Domain;

use Middag\Moodle\Domain\AbstractMoodleEntity;
use Middag\Moodle\Domain\Group\Group;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;

/** @internal */
#[CoversClass(AbstractMoodleEntity::class)]
final class EntityCredentialTest extends TestCase
{
    #[Test]
    public function noPropertyThatNamesACredentialLeavesAnEntity(): void
    {
        $root = dirname(__DIR__, 2) . '/src/Domain/';
        $found = 0;

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $class = 'Middag\Moodle\Domain\\' . str_replace('/', '\\', substr($file->getPathname(), strlen($root), -4));

            if (!is_subclass_of($class, AbstractMoodleEntity::class) || (new ReflectionClass($class))->isAbstract()) {
                continue;
            }

            $withheld = (new ReflectionMethod($class, 'withheld'))->invoke((new ReflectionClass($class))->newInstanceWithoutConstructor());

            foreach ((new ReflectionClass($class))->getProperties() as $property) {
                if (preg_match('/password|secret|token|apikey|privatekey|enrolmentkey/i', $property->getName()) === 1) {
                    ++$found;
                    self::assertContains($property->getName(), $withheld, $class);
                }
            }
        }

        self::assertGreaterThanOrEqual(4, $found);
    }

    #[Test]
    public function theEnrolmentKeyOfAGroupStaysInTheRecordOnly(): void
    {
        $group = Group::fromRecord((object) ['id' => 2, 'name' => 'A', 'enrolmentkey' => 'group-key']);

        self::assertStringNotContainsString('group-key', (string) json_encode($group));
        self::assertSame('group-key', $group->toRecord()->enrolmentkey);
    }
}
