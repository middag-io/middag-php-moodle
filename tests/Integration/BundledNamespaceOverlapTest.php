<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use core_component;
use FilesystemIterator;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

/**
 * The library's runtime packages against the namespaces this Moodle registers
 * itself (`core_component`'s PSR-4 map and, on 5.1+, Moodle's own Composer
 * vendor): an overlapping package the library requires must be used by
 * `src/`, and its major must equal the one Moodle bundles unless the gap is
 * listed, with its reason, in tests/Integration/bundled-major-gaps.json.
 *
 * @internal
 */
#[CoversNothing]
final class BundledNamespaceOverlapTest extends MoodleSiteTestCase
{
    #[Test]
    public function noOverlappingRequirementIsUnused(): void
    {
        $root = dirname(__DIR__, 2);
        $require = array_keys((array) (json_decode((string) file_get_contents($root . '/composer.json'), true)['require'] ?? []));
        $source = $this->sourceText($root . '/src');
        $unused = [];

        foreach ($this->overlaps() as $package => $overlap) {
            if (!in_array($package, $require, true)) {
                continue;
            }

            $used = false;

            foreach ($overlap['prefixes'] as $prefix) {
                $used = $used || str_contains($source, rtrim($prefix, '\\'));
            }

            if (!$used) {
                $unused[] = $package;
            }
        }

        self::assertSame([], $unused, 'required packages that overlap Moodle but src/ never uses');
    }

    #[Test]
    public function everyMajorGapWithMoodleIsListed(): void
    {
        global $CFG;

        $branch = (string) ($CFG->branch ?? '');
        $listed = (array) (json_decode((string) file_get_contents(__DIR__ . '/bundled-major-gaps.json'), true)['gaps'] ?? []);
        $report = [];
        $unlisted = [];
        $observed = [];

        foreach ($this->overlaps() as $package => $overlap) {
            $ours = $this->major($overlap['ours']);
            $theirs = $this->major($overlap['moodle']);
            $report[] = sprintf('%s: library %s, Moodle %s', $package, $overlap['ours'], $overlap['moodle'] ?? 'unknown');

            if ($theirs === null || $ours === $theirs) {
                continue;
            }

            $observed[] = $package;

            if (!isset($listed[$package][$branch])) {
                $unlisted[] = sprintf('%s (library %s, Moodle %s %s)', $package, $overlap['ours'], $branch, $overlap['moodle']);
            }
        }

        fwrite(STDERR, PHP_EOL . 'Packages overlapping Moodle ' . $branch . ':' . PHP_EOL . '  ' . implode(PHP_EOL . '  ', $report) . PHP_EOL);
        self::assertSame([], $unlisted, 'major gaps with the copy Moodle bundles that bundled-major-gaps.json does not list');

        // A gap listed for this branch is one this branch really has.
        $stale = array_values(array_filter(
            array_keys($listed),
            static fn (string $package): bool => isset($listed[$package][$branch]) && !in_array($package, $observed, true),
        ));
        self::assertSame([], $stale, 'gaps bundled-major-gaps.json lists for Moodle ' . $branch . ' that the site does not have');
    }

    /**
     * @return array<string, array{prefixes: list<string>, ours: string, moodle: ?string}>
     */
    private function overlaps(): array
    {
        $moodle = $this->moodleNamespaces();
        $byName = $this->moodlePackageVersions();
        $overlaps = [];

        foreach ($this->libraryPackages() as $package => [$version, $prefixes]) {
            foreach ($prefixes as $prefix) {
                foreach ($moodle as $theirs => $theirVersion) {
                    if (str_starts_with($prefix, $theirs) || str_starts_with($theirs, $prefix)) {
                        $overlaps[$package] ??= ['prefixes' => [], 'ours' => $version, 'moodle' => $theirVersion];
                        $overlaps[$package]['prefixes'][] = $prefix;
                        $overlaps[$package]['moodle'] ??= $theirVersion;
                    }
                }
            }
        }

        // Several packages can share one namespace (psr/http-message and
        // psr/http-factory): Moodle's version of the same package wins.
        foreach ($overlaps as $package => $overlap) {
            if (isset($byName[$package])) {
                $overlaps[$package]['moodle'] = $byName[$package];
            }
        }

        ksort($overlaps);

        return $overlaps;
    }

    /**
     * The library's runtime packages: name => [version, PSR-4 prefixes].
     *
     * @return array<string, array{string, list<string>}>
     */
    private function libraryPackages(): array
    {
        $installed = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/vendor/composer/installed.json'), true);
        $dev = (array) ($installed['dev-package-names'] ?? []);
        $packages = [];

        foreach ((array) ($installed['packages'] ?? []) as $package) {
            $name = (string) $package['name'];

            if (in_array($name, $dev, true)) {
                continue;
            }

            $prefixes = array_map(static fn (int|string $prefix): string => trim((string) $prefix, '\\') . '\\', array_keys((array) ($package['autoload']['psr-4'] ?? [])));

            if ($prefixes !== []) {
                $packages[$name] = [ltrim((string) $package['version'], 'v'), $prefixes];
            }
        }

        return $packages;
    }

    /**
     * Every namespace prefix this Moodle registers itself, with the version of
     * the copy when Moodle states it.
     *
     * @return array<string, ?string>
     */
    private function moodleNamespaces(): array
    {
        global $CFG;

        $namespaces = [];
        $versions = $this->thirdPartyVersions();
        $map = (array) (new ReflectionClass(core_component::class))->getStaticPropertyValue('psr4namespaces');

        foreach ($map as $prefix => $paths) {
            $version = null;

            foreach ((array) $paths as $path) {
                foreach ($versions as $location => $candidate) {
                    if (str_starts_with(trim((string) $path, '/') . '/', trim($location, '/') . '/')) {
                        $version = $candidate;
                    }
                }
            }

            $namespaces[trim((string) $prefix, '\\') . '\\'] = $version;
        }

        // Moodle 5.1+ also installs libraries with Composer, next to config.php.
        $installed = dirname((string) $CFG->dirroot) . '/vendor/composer/installed.json';

        if (is_file($installed) && str_ends_with((string) $CFG->dirroot, '/public')) {
            $data = json_decode((string) file_get_contents($installed), true);

            foreach ((array) ($data['packages'] ?? []) as $package) {
                if (in_array((string) $package['name'], (array) ($data['dev-package-names'] ?? []), true)) {
                    continue;
                }

                foreach (array_keys((array) ($package['autoload']['psr-4'] ?? [])) as $prefix) {
                    $namespaces[trim((string) $prefix, '\\') . '\\'] = ltrim((string) $package['version'], 'v');
                }
            }
        }

        return $namespaces;
    }

    /**
     * The version of each package Moodle bundles, by Composer name where Moodle
     * states it: its own Composer vendor (5.1+) and the thirdpartylibs.xml
     * entries whose location is a vendor/package path.
     *
     * @return array<string, string>
     */
    private function moodlePackageVersions(): array
    {
        global $CFG;

        $versions = [];

        foreach ($this->thirdPartyVersions() as $location => $version) {
            if (preg_match('#^lib/([a-z0-9_.-]+/[a-z0-9_.-]+)$#', $location, $match) === 1) {
                $versions[$match[1]] = $version;
            }
        }

        $installed = dirname((string) $CFG->dirroot) . '/vendor/composer/installed.json';

        if (is_file($installed) && str_ends_with((string) $CFG->dirroot, '/public')) {
            foreach ((array) (json_decode((string) file_get_contents($installed), true)['packages'] ?? []) as $package) {
                $versions[(string) $package['name']] = ltrim((string) $package['version'], 'v');
            }
        }

        return $versions;
    }

    /**
     * Locations and versions from Moodle's lib/thirdpartylibs.xml.
     *
     * @return array<string, string>
     */
    private function thirdPartyVersions(): array
    {
        global $CFG;

        $file = $CFG->libdir . '/thirdpartylibs.xml';
        $versions = [];

        if (!is_file($file)) {
            return $versions;
        }

        $xml = simplexml_load_file($file);

        foreach ($xml === false ? [] : $xml->library as $library) {
            $versions['lib/' . trim((string) $library->location, '/')] = (string) $library->version;
        }

        return $versions;
    }

    private function major(?string $version): ?string
    {
        if ($version === null || preg_match('/^(\d+)\./', $version, $match) !== 1) {
            return null;
        }

        return $match[1];
    }

    private function sourceText(string $directory): string
    {
        $text = '';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $text .= (string) file_get_contents($file->getPathname());
            }
        }

        return $text;
    }
}
