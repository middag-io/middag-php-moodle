<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Call;

use core\files\curl_security_helper;
use Middag\Framework\Http\Client\GuardedHttpClient;
use Middag\Framework\Tests\Cases\Call\CallAdapter;
use Middag\Framework\Tests\Cases\Call\Network;
use Middag\Framework\Tests\Cases\CaseSet;
use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Http\Client\MoodleDestinationGuard;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use Middag\Moodle\Tests\Cases\Host\PluginApplication;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** @internal */
final class CallCasesTest extends MoodleTestCase
{
    private static Network $network;

    /** What h02 and h03 say of the limits of the library, at the exact byte: a body that fits is read, and is no JSON. */
    #[Test]
    public function aCallThatSaysNoLimitHasTheOnesOfTheLibrary(): void
    {
        $call = fn (array $answer): array => $this->adapter(CaseSet::named('call')->suite, ['net' => ['answers' => ['GET https://api.example/orders' => [$answer]]]], '')->call(['method' => 'GET', 'to' => 'https://api.example/orders']);
        $slow = $call(['status' => 200, 'takes_ms' => 60_000]);

        self::assertSame(['deadline_exceeded', 30_000], [$slow['code'], $slow['spent_ms']]);
        self::assertSame('answer_not_understood', $call(['status' => 200, 'bytes' => 10 * 1024 * 1024])['code']);
        self::assertSame('answer_too_large', $call(['status' => 200, 'bytes' => 10 * 1024 * 1024 + 1])['code']);
    }

    /** The guard of the library, where the case answers for the names: Moodle and the library ask it, and not the system. */
    public static function guard(): MoodleDestinationGuard
    {
        global $CFG;

        $helper = new class(self::$network) extends curl_security_helper {
            public function __construct(private readonly Network $network) {}

            protected function get_host_list_by_name($host)
            {
                return $this->network->resolve($host) ?: false;
            }
        };

        return new MoodleDestinationGuard($helper, static fn (): array => [], self::$network->resolve(...), $CFG);
    }

    protected static function set(): string
    {
        return 'call';
    }

    protected static function known(): array
    {
        $again = 'The client that a plugin receives makes each call once: it repeats nothing, with a key or without. Work that has to be tried again goes to the queue.';

        return self::ofTheFramework('h34', 'h36', 'h37') + [
            'h07' => new Known(Outcome::Missing, $again, [1 => ['code', 'spent_ms', 'tries']]),
            'h15' => new Known(Outcome::Missing, 'The client has no place for the name of a service inside. A plugin that needs one binds a client of its own, with the guard of the framework and that name.', [1 => ['outcome', 'code', 'arrived']]),
            'h16' => new Known(Outcome::Missing, 'With no place for the name that is trusted, there is no trust that could open the others.', notRun: [1]),
            'h26' => new Known(Outcome::Missing, $again, [1 => ['outcome', 'code', 'tries']]),
            'h27' => new Known(Outcome::Missing, $again, [1 => ['outcome', 'code', 'tries', 'arrived']]),
            'h29' => new Known(Outcome::Missing, $again, [1 => ['outcome', 'code', 'tries', 'spent_ms']]),
            'h30' => new Known(Outcome::Missing, $again, [1 => ['tries']]),
            'h31' => new Known(Outcome::Missing, $again, [1 => ['outcome', 'code', 'tries', 'spent_ms']]),
        ];
    }

    protected function adjust(ContainerBuilder $builder, string $projectDir): void
    {
        $builder->getDefinition(MoodleDestinationGuard::class)->setFactory([self::class, 'guard']);
        $builder->setAlias('cases.client', HttpClientInterface::class)->setPublic(true);
    }

    protected function adapter(array $suite, array $case, string $path): CallAdapter
    {
        return new CallAdapter($suite, $case, $this->client(...));
    }

    /** The client that a service of the plugin receives. Only what is under all its layers is the network of the case. */
    private function client(Network $network): HttpClientInterface
    {
        self::$network = $network;
        $client = (new PluginApplication($this->project->directory, ['environment' => 'test']))->container()->get('cases.client');
        $layer = $client;

        while (!$layer instanceof GuardedHttpClient) {
            $layer = (new ReflectionProperty($layer, 'client'))->getValue($layer);
        }

        // Inside the guarded client, the layer that sends once.
        $once = (new ReflectionProperty($layer, 'client'))->getValue($layer);
        (new ReflectionProperty($once, 'client'))->setValue($once, new MockHttpClient($network->answer(...), null));

        return $client->withOptions(['max_redirects' => CaseSet::named('call')->suite['rules']['hops']]);
    }
}
