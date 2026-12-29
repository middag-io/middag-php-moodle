<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime;

use Closure;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Logging\ErrorLogLogger;
use Psr\Log\LoggerInterface;

/**
 * What a Moodle callback does when its plugin's boot fails.
 *
 * Moodle does not catch an exception from an interface callback (navigation,
 * output hook, fragment, `pluginfile`), and catches only `\Exception` around an
 * observer without delivering the event again. For those two kinds a boot
 * failure writes one `critical` line per process through the `error_log()`
 * logger, which needs no container, and the callback returns its neutral
 * value. Every other kind (tasks, privacy, upgrade steps, external functions,
 * DI export factories, any callback not listed) calls its plugin's kernel
 * directly and lets the boot exception propagate. Only a boot failure is
 * handled here; any other failure propagates for every kind.
 *
 * @api
 */
final class HostCallback
{
    private function __construct() {}

    /**
     * Run an interface callback; a boot failure answers the neutral value.
     *
     * @template T
     *
     * @param Closure(): T $callback
     * @param T            $neutral  `null`, an empty value, or `false` for `pluginfile`
     *
     * @return T
     */
    public static function forInterfaceCallback(Closure $callback, mixed $neutral = null, ?LoggerInterface $logger = null): mixed
    {
        try {
            return $callback();
        } catch (KernelBootException $kernelBootException) {
            self::report($kernelBootException, $logger);

            return $neutral;
        }
    }

    /**
     * Run an event observer; a boot failure is logged and the observer returns.
     *
     * @param Closure(): mixed $callback
     */
    public static function forObserver(Closure $callback, ?LoggerInterface $logger = null): void
    {
        try {
            $callback();
        } catch (KernelBootException $kernelBootException) {
            self::report($kernelBootException, $logger);
        }
    }

    /**
     * @internal
     */
    public static function report(KernelBootException $exception, ?LoggerInterface $logger, string $what = 'The kernel of {kernel} failed to boot; the callback returned its neutral value.'): void
    {
        if ($exception->isRepeat()) {
            return;
        }

        $exception->markRepeated();

        ($logger ?? ErrorLogLogger::filtered())->critical($what, [
            'kernel' => $exception->kernelClass(),
            'exception' => $exception,
        ]);
    }
}
