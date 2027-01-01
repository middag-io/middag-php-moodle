<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Privacy\Fixture;

use Middag\Framework\Filesystem\Contract\OpenFileInterface;

/** @internal */
final readonly class SpyFile implements OpenFileInterface
{
    public function __construct(private string $content) {}

    public function size(): int
    {
        return strlen($this->content);
    }

    public function pieces(int $offset = 0, ?int $length = null): iterable
    {
        yield substr($this->content, $offset, $length);
    }

    public function close(): void {}
}
