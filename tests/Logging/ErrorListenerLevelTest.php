<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Logging;

use core\exception\require_login_exception;
use core\exception\required_capability_exception;
use Middag\Moodle\Tests\Logging\Fixture\FailingController;
use Middag\Moodle\Tests\Logging\Fixture\MappedAndLevelledFailure;
use Middag\Moodle\Tests\Logging\Fixture\MappedFailure;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The level of the one log line of a failure, in Symfony's order: a
 * `middag.exceptions_mapping` entry, then the nearest `#[WithLogLevel]`, then
 * `critical` for a failure without a status or with 500 or more. The Moodle
 * refusals log at `notice`.
 *
 * @internal
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
final class ErrorListenerLevelTest extends EntryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        EntryComposition::install(
            ProductAKernel::class,
            'local_producta',
            static function (ContainerBuilder $builder): void {
                $builder->register(FailingController::class, FailingController::class)->setAutowired(true)->setAutoconfigured(true)->addTag('controller.service_arguments');

                // The product's own entries, set the way a composition root sets them.
                $mapping = $builder->getParameter('middag.exceptions_mapping');
                $mapping[MappedFailure::class] = ['log_level' => 'alert', 'status_code' => null, 'log_channel' => null];
                $mapping[MappedAndLevelledFailure::class] = ['log_level' => 'error', 'status_code' => null, 'log_channel' => null];
                $builder->setParameter('middag.exceptions_mapping', $mapping);
            },
            routes: [
                'capability' => ['/capability', [FailingController::class, 'capability']],
                'login' => ['/login', [FailingController::class, 'login']],
                'attribute' => ['/attribute', [FailingController::class, 'attribute']],
                'mapped' => ['/mapped', [FailingController::class, 'mapped']],
                'both' => ['/both', [FailingController::class, 'both']],
                'plain' => ['/plain', [FailingController::class, 'plain']],
            ],
        );
    }

    #[Test]
    public function theMoodleRefusalsLogAtNoticeWithTheStatusTheyAnswer(): void
    {
        $capability = $this->serve('/capability');
        self::assertSame(403, $capability->getStatusCode());
        self::assertSame('notice', RecordingLogger::$records[0]['level']);
        // A mapped status wraps the failure in an HTTP exception; the failure is its previous.
        self::assertInstanceOf(required_capability_exception::class, RecordingLogger::$records[0]['context']['exception']->getPrevious());

        RecordingLogger::$records = [];
        $login = $this->serve('/login');
        self::assertSame(401, $login->getStatusCode());
        self::assertSame('notice', RecordingLogger::$records[0]['level']);
        self::assertInstanceOf(require_login_exception::class, RecordingLogger::$records[0]['context']['exception']->getPrevious());
    }

    #[Test]
    public function aClassLevelAttributeIsUsedWhenNothingIsMapped(): void
    {
        $this->serve('/attribute');

        self::assertSame('warning', RecordingLogger::$records[0]['level']);
    }

    #[Test]
    public function aMappingEntryOfTheProductIsUsed(): void
    {
        $this->serve('/mapped');

        self::assertSame('alert', RecordingLogger::$records[0]['level']);
    }

    #[Test]
    public function theMappingWinsOverTheAttribute(): void
    {
        $this->serve('/both');

        self::assertSame('error', RecordingLogger::$records[0]['level']);
        self::assertInstanceOf(MappedAndLevelledFailure::class, RecordingLogger::$records[0]['context']['exception']);
    }

    #[Test]
    public function aFailureWithoutAStatusOrALevelIsCritical(): void
    {
        $response = $this->serve('/plain');

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('critical', RecordingLogger::$records[0]['level']);
    }

    #[Test]
    public function eachFailureLogsOnce(): void
    {
        foreach (['/capability', '/login', '/attribute', '/mapped', '/both', '/plain'] as $path) {
            RecordingLogger::$records = [];
            $this->serve($path);

            self::assertCount(1, RecordingLogger::$records, $path);
        }
    }

    private function serve(string $path): Response
    {
        $request = Request::create($path);
        $request->headers->set('Accept', 'application/json');

        return ProductAKernel::handleRequest($request);
    }
}
