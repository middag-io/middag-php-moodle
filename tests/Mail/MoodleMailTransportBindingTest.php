<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Mail;

use Middag\Moodle\Mail\MoodleMailTransport;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * `configure()` binds the transport and a mailer over it, so a product sends
 * through `MailerInterface` and the mail reaches `email_to_user()`.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class MoodleMailTransportBindingTest extends MailTransportTestCase
{
    #[Test]
    public function theTransportIsBoundAndTheMailerSendsThroughIt(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        self::assertSame(MoodleMailTransport::class, $builder->findDefinition(TransportInterface::class)->getClass());

        $mailer = $builder->get(MailerInterface::class);
        self::assertInstanceOf(MailerInterface::class, $mailer);
        $mailer->send($this->email());

        self::assertCount(1, $this->sent());
        self::assertSame('jane@example.org', $this->sent()[0]['to']->email);
    }
}
