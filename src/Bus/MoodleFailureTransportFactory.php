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

use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportFactoryInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * Builds {@see MoodleFailureTransport} from the DSN `moodle-failed://default`.
 *
 * The DSN carries no table: the factory uses the one table the consumer passed
 * to the `MoodleBootstrap` constructor.
 *
 * @implements TransportFactoryInterface<MoodleFailureTransport>
 *
 * @internal registered by MoodleBootstrap::configure()
 */
final readonly class MoodleFailureTransportFactory implements TransportFactoryInterface
{
    public const string SCHEME = 'moodle-failed://';

    public const string HOST = 'default';

    public function __construct(
        private string $table,
        private ?LoggerInterface $logger = null,
    ) {}

    public function createTransport(#[SensitiveParameter] string $dsn, #[SensitiveParameter] array $options, SerializerInterface $serializer): TransportInterface
    {
        if (substr($dsn, strlen(self::SCHEME)) !== self::HOST) {
            throw new InvalidArgumentException(sprintf('The only DSN of the failure transport is "%s%s".', self::SCHEME, self::HOST));
        }

        return new MoodleFailureTransport($this->table, $serializer, $this->logger);
    }

    public function supports(#[SensitiveParameter] string $dsn, #[SensitiveParameter] array $options): bool
    {
        return str_starts_with($dsn, self::SCHEME);
    }
}
