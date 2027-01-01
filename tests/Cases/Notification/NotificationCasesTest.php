<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Notification;

use Middag\Framework\Mail\MailDestination;
use Middag\Framework\Tests\Cases\Notification\NotificationAdapter;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** @internal */
final class NotificationCasesTest extends MoodleTestCase
{
    private NotificationAdapter $notices;

    protected static function set(): string
    {
        return 'notification';
    }

    protected static function known(): array
    {
        return [];
    }

    /** As a plugin that says where the mail goes when the site is not a production. One that says nothing binds nothing. */
    protected function adjust(ContainerBuilder $builder, string $projectDir): void
    {
        if ($builder->getParameter('kernel.environment') === 'staging') {
            $safe = (new ReflectionProperty($this->notices, 'safe'))->getValue($this->notices);
            $builder->register(MailDestination::class, MailDestination::class)->setFactory([MailDestination::class, 'only'])->setArguments([$safe]);
        }
    }

    protected function adapter(array $suite, array $case, string $path): NotificationAdapter
    {
        return $this->notices = new NotificationAdapter($suite, $this->project->directory);
    }
}
