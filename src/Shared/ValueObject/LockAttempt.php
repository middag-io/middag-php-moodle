<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Shared\ValueObject;

use LogicException;
use Middag\Moodle\Support\LockSupport;

/**
 * What {@see LockSupport::attempt()} did: the work ran, or the resource was busy.
 *
 * @template T
 *
 * @api
 */
final readonly class LockAttempt
{
    private function __construct(
        public bool $ran,
        private mixed $value,
    ) {}

    /**
     * @internal built by LockSupport
     *
     * @template V
     *
     * @param V $value
     *
     * @return self<V>
     */
    public static function ran(mixed $value): self
    {
        return new self(true, $value);
    }

    /**
     * @internal built by LockSupport
     *
     * @return self<never>
     */
    public static function busy(): self
    {
        return new self(false, null);
    }

    /**
     * What the work returned.
     *
     * @return T
     *
     * @throws LogicException when the work did not run: there is no value, and
     *                        null would read as one the work returned
     */
    public function value(): mixed
    {
        if (!$this->ran) {
            throw new LogicException('The work did not run: the resource was busy.');
        }

        return $this->value;
    }
}
