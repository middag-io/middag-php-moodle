<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime;

use Closure;
use core\check\result;
use Middag\Moodle\Runtime\MoodleLibraryVersionCheck;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * Which registered sets the version check compares on a Moodle site (MDL-026):
 * only sets with a `middag-io/*` package, so Moodle's own vendor directory
 * (5.1 and newer ship one) raises nothing; polyfills, contracts and
 * development-only entries are not compared; an unreadable third-party set
 * does not hide a mix between two products.
 *
 * @internal
 */
#[CoversClass(MoodleLibraryVersionCheck::class)]
#[RunTestsInSeparateProcesses]
final class LibraryVersionMixTest extends KernelTestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir() . '/mdl-version-mix-' . getmypid();
        @mkdir($this->root . '/producta/vendor', 0o777, true);
        $GLOBALS['__middag_test_component_dir'] = $this->root . '/producta';
        unset($GLOBALS['__middag_test_cache_store']);
        ini_set('error_log', $this->root . '/error.log');
    }

    protected function tearDown(): void
    {
        @unlink($this->root . '/error.log');
        @rmdir($this->root . '/producta/vendor');
        @rmdir($this->root . '/producta');
        @rmdir($this->root);
        unset($GLOBALS['__middag_test_cache_store'], $GLOBALS['__middag_test_component_dir']);

        parent::tearDown();
    }

    #[Test]
    public function aSingleProductOnMoodle51RaisesNoError(): void
    {
        // Moodle's own vendor directory: symfony/* at another minor, no middag-io/*.
        $result = $this->check(['/moodle/vendor' => $this->set('moodle/moodle', [
            'symfony/http-foundation' => '6.4.0',
            'symfony/routing' => '6.4.0',
        ])]);

        self::assertSame(result::OK, $result->get_status());
    }

    #[Test]
    public function polyfillsAndContractsAreNotCompared(): void
    {
        $result = $this->check(['/other/vendor' => $this->set('acme/other', [
            'middag-io/framework' => 'v2.0.0-rc.11',
            'symfony/http-foundation' => '7.4.0',
            'symfony/polyfill-mbstring' => '1.20.0',
            'symfony/service-contracts' => '2.5.0',
            'acme/dev-tool' => ['3.0.0', true],
        ])]);

        self::assertSame(result::OK, $result->get_status());
    }

    #[Test]
    public function anUnreadableThirdPartySetDoesNotHideAMix(): void
    {
        $result = $this->check([
            '/unreadable/vendor' => null,
            '/other/vendor' => $this->set('acme/other', ['middag-io/framework' => 'v2.0.0-rc.9', 'symfony/http-foundation' => '7.4.0']),
        ]);

        self::assertSame(result::ERROR, $result->get_status());
        self::assertStringContainsString('v2.0.0-rc.9', $result->get_details());
    }

    /**
     * @param array<string, null|array<string, mixed>> $others
     */
    private function check(array $others): result
    {
        $own = [$this->root . '/producta/vendor' => $this->set('acme/producta', [
            'middag-io/framework' => 'v2.0.0-rc.11',
            'symfony/http-foundation' => '7.4.0',
            'symfony/polyfill-mbstring' => '1.31.0',
            'symfony/service-contracts' => '3.6.0',
        ])];

        return (new MoodleLibraryVersionCheck(ProductAKernel::class, static fn (): array => $own + $others))->get_result();
    }

    /**
     * An `installed.php` set: each package at its pretty version, or with a
     * `[version, devRequirement]` pair.
     *
     * @param array<string, array{0: string, 1: bool}|string> $packages
     *
     * @return array<string, mixed>
     */
    private function set(string $root, array $packages): array
    {
        $versions = [];

        foreach ($packages as $name => $package) {
            [$pretty, $dev] = \is_array($package) ? $package : [$package, false];
            $normalised = preg_replace(['/^v/', '/-rc\.(\d+)$/'], ['', '.0-RC$1'], $pretty);
            $versions[$name] = ['version' => $normalised, 'pretty_version' => $pretty, 'dev_requirement' => $dev];
        }

        return ['root' => ['name' => $root], 'versions' => $versions];
    }
}
