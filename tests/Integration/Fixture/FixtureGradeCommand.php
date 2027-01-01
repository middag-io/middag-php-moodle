<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use Middag\Framework\Privacy\Contract\PersonalMessageInterface;

/**
 * A message about one student, which a teacher sends.
 */
final readonly class FixtureGradeCommand implements PersonalMessageInterface
{
    public function __construct(public int $student, public string $grade) {}

    public function personId(): int
    {
        return $this->student;
    }

    public function fieldsLeftOut(): array
    {
        return [];
    }

    public function toPayload(): array
    {
        return ['student' => $this->student, 'grade' => $this->grade, 'token' => 'k-111'];
    }

    public static function fromPayload(array $payload): static
    {
        return new self($payload['student'], $payload['grade']);
    }
}
