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

use RuntimeException;
use Throwable;

/**
 * The boot of a product's kernel failed.
 *
 * The base kernel keeps the exception for the process: a later call of the
 * same product rethrows it without building again. {@see isRepeat()} is false
 * on the first throw and true afterwards, so a caller writes its `critical`
 * line once per process.
 *
 * @api
 */
final class KernelBootException extends RuntimeException
{
    private bool $repeat = false;

    /**
     * @param class-string $kernelClass the product's kernel class
     */
    public function __construct(
        private readonly string $kernelClass,
        Throwable $previous,
    ) {
        parent::__construct(
            sprintf('The kernel of %s failed to boot: %s', $kernelClass, $previous->getMessage()),
            0,
            $previous,
        );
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
}
