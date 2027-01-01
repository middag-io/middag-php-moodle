<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Client;

use Middag\Framework\Http\Client\DestinationGuardInterface;
use Middag\Framework\Http\Client\GuardedHttpClient;
use Middag\Framework\Http\Client\RequestIdHttpClient;
use Middag\Framework\Http\HttpClientFactory;
use Middag\Moodle\Http\Client\MoodleDestinationGuard;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Http\Client\Fixture\FakeCurlSecurityHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use ReflectionClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The Moodle HTTP client is the framework's `GuardedHttpClient` with the
 * Moodle guard, its PSR-18 view is `createPsr18()`'s `Psr18Client`, and the
 * library has no client class of its own.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
#[CoversClass(MoodleDestinationGuard::class)]
final class MoodleHttpClientBindingTest extends TestCase
{
    #[Test]
    public function theContainerBindsGuardedHttpClientAndItsPsr18View(): void
    {
        $builder = new ContainerBuilder();
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        $client = $builder->findDefinition(HttpClientInterface::class);
        self::assertSame(RequestIdHttpClient::class, $client->getClass());
        self::assertFalse($client->isPublic());

        $guarded = $client->getArgument(0);
        self::assertInstanceOf(Definition::class, $guarded);
        self::assertSame(GuardedHttpClient::class, $guarded->getClass());
        self::assertSame([MoodleBootstrap::class, 'httpClient'], $guarded->getFactory());
        self::assertSame(MoodleDestinationGuard::class, (string) $guarded->getArgument(0));

        $psr = $builder->findDefinition(ClientInterface::class);
        self::assertSame(Psr18Client::class, $psr->getClass());
        self::assertSame([HttpClientFactory::class, 'createPsr18'], $psr->getFactory());
        self::assertSame(HttpClientInterface::class, (string) $psr->getArgument(0));

        $guard = $builder->findDefinition(DestinationGuardInterface::class);
        self::assertSame(MoodleDestinationGuard::class, $guard->getClass());
        self::assertSame([MoodleDestinationGuard::class, 'fromMoodle'], $guard->getFactory());
    }

    #[Test]
    public function theFactoryBuildsGuardedHttpClientAndCreatePsr18ReturnsPsr18Client(): void
    {
        $client = MoodleBootstrap::httpClient(new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (): array => ['93.184.216.34']));

        self::assertInstanceOf(GuardedHttpClient::class, $client);
        self::assertInstanceOf(Psr18Client::class, HttpClientFactory::createPsr18($client));
    }

    #[Test]
    public function noOtherClientClassExists(): void
    {
        $files = glob(dirname(__DIR__, 3) . '/src/Http/Client/*.php') ?: [];

        self::assertSame(['MoodleDestinationGuard.php'], array_map(basename(...), $files));

        foreach (glob(dirname(__DIR__, 3) . '/src/{,*/,*/*/,*/*/*/}*.php', GLOB_BRACE) ?: [] as $file) {
            $source = (string) file_get_contents($file);
            self::assertDoesNotMatchRegularExpression('/implements[^{]*\bHttpClientInterface\b/', $source, $file);
            self::assertStringNotContainsString('AsyncDecoratorTrait', $source, $file);
        }

        self::assertFalse(class_exists('Middag\Moodle\Http\Client\HttpClientAdapter'));
    }

    #[Test]
    public function theGuardIsFinalAndInternal(): void
    {
        $guard = new ReflectionClass(MoodleDestinationGuard::class);

        self::assertTrue($guard->isFinal());
        self::assertStringContainsString('@internal', (string) $guard->getDocComment());
        self::assertStringNotContainsString('@api', (string) $guard->getDocComment());
    }
}
