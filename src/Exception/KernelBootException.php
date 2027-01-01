<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Exception;

use RuntimeException;
use Throwable;

/**
 * The boot of a plugin's kernel failed.
 *
 * The base kernel keeps the exception for the process: a later call of the
 * same plugin rethrows it without building again. {@see isRepeat()} is false
 * on the first throw and true afterwards, so a caller writes its `critical`
 * line once per process.
 *
 * @api
 */
final class KernelBootException extends RuntimeException
{
    private bool $repeat = false;

    /**
     * @param class-string $kernelClass the plugin's kernel class
     */
    public function __construct(
        private readonly string $kernelClass,
        Throwable $previous,
    ) {
        parent::__construct(self::text($kernelClass, $previous, PHP_SAPI), 0, $previous);
    }

    /**
     * Moodle is being installed or updated, and the plugin does not start
     * meanwhile. Nothing failed, so no caller writes a line about it.
     *
     * @param class-string $kernelClass
     *
     * @internal
     */
    public static function whileMoodleIsUpdated(string $kernelClass): self
    {
        $exception = new self($kernelClass, new RuntimeException('Moodle is being installed or updated, and the plugin does not start meanwhile.'));
        $exception->repeat = true;

        return $exception;
    }

    /**
     * @return class-string
     */
    public function kernelClass(): string
    {
        return $this->kernelClass;
    }

    /** True once the exception was already thrown in this process. */
    public function isRepeat(): bool
    {
        return $this->repeat;
    }

    /**
     * @internal the base kernel marks the exception before it rethrows it
     */
    public function markRepeated(): void
    {
        $this->repeat = true;
    }

    /**
     * Moodle shows this text to the visitor of a page, so the cause is only in
     * the one of a command.
     */
    private static function text(string $kernelClass, Throwable $previous, string $sapi): string
    {
        return $sapi === 'cli'
            ? sprintf('The kernel of %s failed to boot: %s', $kernelClass, $previous->getMessage())
            : sprintf('The kernel of %s failed to boot (%s).', $kernelClass, $previous::class);
    }
}
