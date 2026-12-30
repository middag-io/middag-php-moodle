<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Bus;

use Middag\Framework\Bus\DeliveryPolicies;
use Middag\Framework\Bus\Schedule\QueuedTurns;
use Middag\Moodle\Domain\Task\Contract\AdhocServiceInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportFactoryInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * Builds {@see MoodleAdhocTransport} from the DSN `moodle-adhoc://<name>`.
 *
 * The option `task` names the {@see AbstractMessengerAdhocTask} subclass that
 * runs one envelope; the Symfony option `transport_name` is the name the
 * transport is registered under, and the host part of the DSN must equal it.
 * Each transport needs its own task class: the factory refuses a task class
 * that another transport already uses, so two transports never claim each
 * other's rows.
 *
 * @implements TransportFactoryInterface<MoodleAdhocTransport>
 *
 * @internal registered by MoodleBootstrap::configure()
 */
final class MoodleAdhocTransportFactory implements TransportFactoryInterface
{
    public const string SCHEME = 'moodle-adhoc://';

    /** @var array<class-string<AbstractMessengerAdhocTask>, string> the transport name that owns each task class */
    private array $owners = [];

    public function __construct(
        private readonly AdhocServiceInterface $adhocService,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?UnreadableRows $unreadable = null,
        private readonly ?DeliveryPolicies $policies = null,
        private readonly ?QueuedTurns $turns = null,
    ) {}

    public function createTransport(#[SensitiveParameter] string $dsn, #[SensitiveParameter] array $options, SerializerInterface $serializer): TransportInterface
    {
        $name = $options['transport_name'] ?? null;
        $host = substr($dsn, strlen(self::SCHEME));

        if (!is_string($name) || $name === '' || $host !== $name) {
            throw new InvalidArgumentException(sprintf(
                'The host of the DSN "%s" must equal the name the transport is registered under.',
                self::SCHEME . '<name>',
            ));
        }

        $task = $options['task'] ?? null;

        if (!is_string($task) || !is_subclass_of($task, AbstractMessengerAdhocTask::class)) {
            throw new InvalidArgumentException(sprintf(
                'The transport "%s" needs the option "task": a subclass of %s.',
                $name,
                AbstractMessengerAdhocTask::class,
            ));
        }

        $owner = $this->owners[$task] ?? $name;

        if ($owner !== $name) {
            throw new InvalidArgumentException(sprintf(
                'The transports "%s" and "%s" share the task %s; each transport needs its own task class.',
                $owner,
                $name,
                $task,
            ));
        }

        $this->owners[$task] = $name;

        return new MoodleAdhocTransport($this->adhocService, $task, $name, $serializer, $this->logger, $this->unreadable, $this->policies, $this->turns);
    }

    public function supports(#[SensitiveParameter] string $dsn, #[SensitiveParameter] array $options): bool
    {
        return str_starts_with($dsn, self::SCHEME);
    }
}
