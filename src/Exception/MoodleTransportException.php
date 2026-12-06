<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Exception;

use Middag\Framework\Exception\MiddagInfrastructureException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * Raised when the outbound HTTP client refuses a destination.
 *
 * It implements Symfony's `TransportExceptionInterface`, so a refused
 * destination and a transport failure are caught as one type. It belongs to
 * the HTTP client only: a queue failure throws Messenger's own exception.
 * In the framework exception family the kernel maps it to HTTP 500, like any
 * other infrastructure failure.
 *
 * @api
 */
final class MoodleTransportException extends MiddagInfrastructureException implements TransportExceptionInterface {}
