<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Conformance;

use Middag\Framework\Mail\Conformance\MailTransportConformanceTestCase;
use Middag\Moodle\Mail\MoodleMailTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * The mail transport passes the framework's conformance kit.
 *
 * @internal
 */
#[CoversClass(MoodleMailTransport::class)]
final class MoodleMailTransportTest extends MailTransportConformanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['__middag_test_emails'] = [];
        unset($GLOBALS['__middag_test_email_result']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_emails'], $GLOBALS['__middag_test_email_result']);

        parent::tearDown();
    }

    protected function createTransport(): TransportInterface
    {
        return new MoodleMailTransport();
    }

    protected function delivered(): array
    {
        return $GLOBALS['__middag_test_emails'] ?? [];
    }

    protected function acceptedRecipients(): array
    {
        return ['jane@example.org'];
    }
}
