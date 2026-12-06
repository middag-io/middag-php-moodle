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

use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Tests\Runtime\Fixture\DumpDirectory;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Config\ConfigCache;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The dump is written atomically; with debug on it refreshes when a source
 * file changes, with debug off it is trusted, and a code change without a
 * version change keeps the old dump until a purge.
 *
 * @internal
 */
#[CoversClass(MoodleContainerCache::class)]
#[RunTestsInSeparateProcesses]
final class ContainerDumpFreshnessTest extends TestCase
{
    private string $directory;

    private string $source;

    protected function setUp(): void
    {
        $this->directory = DumpDirectory::create();
        $this->source = $this->directory . '/Source.php';
        file_put_contents($this->source, '<?php');
        touch($this->source, time() - 100);
    }

    protected function tearDown(): void
    {
        DumpDirectory::remove($this->directory);
    }

    #[Test]
    public function theDumpIsWrittenAtomically(): void
    {
        $cache = $this->cache(false);
        $cache->dump($this->builder('first'));

        $files = array_map('basename', glob(\dirname($cache->path()) . '/*') ?: []);

        // The dump and the metadata of ConfigCache, and no temporary file left behind.
        self::assertContains(basename($cache->path()), $files);
        self::assertSame([], array_filter($files, static fn (string $file): bool => !str_starts_with($file, $cache->className())));
        // A complete dump parses; a truncated one does not.
        $dump = (string) file_get_contents($cache->path());
        self::assertStringEndsWith("\n", $dump);
        self::assertNotSame([], PhpToken::tokenize($dump, TOKEN_PARSE));
    }

    #[Test]
    public function debugRefreshesOnASourceChange(): void
    {
        $cache = $this->cache(true);
        $cache->dump($this->builder('first'));

        // Symfony memoises a resource check per process, so the only check is after the change.
        touch($this->source, time() + 10);
        clearstatcache();

        self::assertNull($this->cache(true)->isFreshForTest());
    }

    #[Test]
    public function noDebugTrustsTheDump(): void
    {
        $cache = $this->cache(false);
        $cache->dump($this->builder('first'));

        touch($this->source, time() + 10);
        clearstatcache();

        self::assertNotNull($this->cache(false)->isFreshForTest());
    }

    #[Test]
    public function aCodeChangeWithoutAVersionChangeKeepsTheDumpUntilAPurge(): void
    {
        $this->cache(false)->dump($this->builder('first'));

        // The code changed, the version did not: the next request reads the old dump.
        $warm = $this->cache(false)->load();
        self::assertNotNull($warm);
        self::assertSame('first', $warm->get(FixtureGreeter::class)->greet());

        // Moodle's purge removes the local cache directory; the next request recompiles.
        DumpDirectory::remove($this->directory . '/middag');
        self::assertNull($this->cache(false)->isFreshForTest());
    }

    private function cache(bool $debug): FreshnessCache
    {
        return new FreshnessCache(new MoodleContainerCache('local_example', 'test', $debug, '2026120500', $this->directory));
    }

    private function builder(string $greeting): ContainerBuilder
    {
        $builder = FixtureComposition::compile($greeting === 'first' ? 'first' : 'second');
        $builder->addResource(new FileResource($this->source));

        return $builder;
    }
}

/**
 * Reads freshness through load() without declaring the dumped class twice.
 *
 * @internal
 */
final readonly class FreshnessCache
{
    public function __construct(
        private MoodleContainerCache $cache,
    ) {}

    public function dump(ContainerBuilder $builder): void
    {
        $this->cache->dump($builder);
    }

    public function load(): ?ContainerInterface
    {
        return $this->cache->load();
    }

    public function isFreshForTest(): ?bool
    {
        return (new ConfigCache($this->cache->path(), $this->cache->key()['debug']))->isFresh() ? true : null;
    }

    public function path(): string
    {
        return $this->cache->path();
    }

    public function className(): string
    {
        return $this->cache->className();
    }
}
