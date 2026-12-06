<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Loader;

use LogicException;
use Middag\Moodle\Runtime\Loader\FacadeLoader;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAGreeterFacade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * FacadeLoader reads only the declared directories under `classes/`,
 * defaults to `classes/facade`, and has no fixed scan and no cache.
 *
 * @internal
 */
#[CoversClass(FacadeLoader::class)]
final class FacadeLoaderDirectoriesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/middag-facades-' . bin2hex(random_bytes(6));

        foreach (['classes/facade', 'classes/other', 'extensions/x'] as $directory) {
            mkdir($this->root . '/' . $directory, 0o777, true);
        }

        // The fixture namespace stands in for the component: classes/ maps to it.
        file_put_contents($this->root . '/classes/facade/ProductAGreeterFacade.php', '<?php');
        file_put_contents($this->root . '/classes/other/ProductAGreeterFacade.php', '<?php');
        file_put_contents($this->root . '/extensions/x/greeter_facade.php', '<?php');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    #[Test]
    public function readsOnlyTheDeclaredDirectories(): void
    {
        // classes/ maps to the namespace root, so classes/Fixture maps to its Fixture namespace.
        mkdir($this->root . '/classes/Fixture');
        file_put_contents($this->root . '/classes/Fixture/ProductAGreeterFacade.php', '<?php');

        self::assertSame(['ProductAGreeterFacade' => ProductAGreeterFacade::class], (new FacadeLoader($this->root, 'Middag\Moodle\Tests\Runtime', ['classes/Fixture']))->getDefinitions());
        self::assertSame([], (new FacadeLoader($this->root, 'Middag\Moodle\Tests\Runtime', ['classes/other']))->getDefinitions());
    }

    #[Test]
    public function defaultsToClassesFacade(): void
    {
        self::assertSame(['classes/facade'], (new ReflectionClass(FacadeLoader::class))->getConstructor()?->getParameters()[2]->getDefaultValue());
        self::assertSame('classes/facade', FacadeLoader::DEFAULT_DIRECTORY);

        $this->expectException(LogicException::class);
        new FacadeLoader($this->root, 'local_example', ['extensions']);
    }

    #[Test]
    public function thereIsNoFixedExtensionsScan(): void
    {
        $code = (string) file_get_contents((string) (new ReflectionClass(FacadeLoader::class))->getFileName());

        self::assertStringNotContainsString('extensions/', $code);
        self::assertStringNotContainsString('CacheSupport', $code);
        self::assertSame([], (new FacadeLoader($this->root, 'local_example'))->getDefinitions());
    }
}
