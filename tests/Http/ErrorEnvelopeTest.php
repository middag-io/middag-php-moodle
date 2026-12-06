<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http;

use Middag\Framework\Exception\ErrorCode;
use Middag\Framework\Http\Response\ErrorEnvelope;
use Middag\Moodle\Http\Controller\AbstractApiController;
use Middag\Moodle\Tests\Http\Routing\Fixture\BasesApiController;
use Middag\Moodle\Tests\Http\Routing\Fixture\RoutedKernelTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * An API action answers an error with the framework's envelope: `success`,
 * `error` (the code of the status) and `message`, and no `error_code`.
 * A debug member appears only on a 5xx of a request marked as debug, and an
 * exception no action caught is the same envelope with a generic message.
 *
 * @internal
 */
#[CoversClass(AbstractApiController::class)]
#[CoversClass(ErrorEnvelope::class)]
#[RunTestsInSeparateProcesses]
final class ErrorEnvelopeTest extends RoutedKernelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->install([BasesApiController::class]);
    }

    #[Test]
    public function aSuccessCarriesTheSuccessMember(): void
    {
        $response = $this->serve('/bases-api/ok');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['id' => 1, 'success' => true], self::json($response));
    }

    #[Test]
    public function aNotFoundIsTheEnvelope(): void
    {
        $response = $this->serve('/bases-api/missing');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame(ErrorEnvelope::body(ErrorCode::resolve(404), 'Resource not found'), self::json($response));
    }

    #[Test]
    public function aForbiddenIsTheEnvelope(): void
    {
        $response = $this->serve('/bases-api/forbidden');

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(ErrorEnvelope::body(ErrorCode::resolve(403), 'Access denied'), self::json($response));
    }

    #[Test]
    public function aBadRequestNamesItsErrorCodeInTheErrorMember(): void
    {
        $body = self::json($this->serve('/bases-api/invalid'));

        self::assertSame(['success' => false, 'error' => ErrorCode::resolve(400), 'message' => 'Bad input'], $body);
        self::assertArrayNotHasKey('error_code', $body);
    }

    #[Test]
    public function anUncaughtExceptionIsTheEnvelopeWithAGenericMessage(): void
    {
        $response = $this->serve('/bases-api/boom');
        $body = self::json($response);

        self::assertSame(500, $response->getStatusCode());
        self::assertFalse($body['success']);
        self::assertSame(ErrorCode::resolve(500), $body['error']);
        self::assertStringNotContainsString('internal detail', (string) $response->getContent());
    }

    #[Test]
    public function debugIsOmittedUnlessTheRequestIsMarkedAsDebug(): void
    {
        self::assertArrayNotHasKey('debug', self::json($this->serve('/bases-api/boom-debug')));
    }

    #[Test]
    public function theEnvelopeBodyHasTheThreeMembersOnly(): void
    {
        self::assertSame(['success' => false, 'error' => 'forbidden', 'message' => 'No'], ErrorEnvelope::body('forbidden', 'No'));
    }
}
