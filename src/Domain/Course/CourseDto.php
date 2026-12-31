<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Domain\Course;

/**
 * Lightweight course projection for API responses and transport.
 *
 * Contains only the most commonly needed course fields, avoiding
 * the full 28-property course entity when only basic info is required.
 *
 * @internal
 */
final readonly class CourseDto
{
    public function __construct(
        public int $id,
        public string $fullname,
        public string $shortname,
        public int $category,
        public ?string $idnumber = null,
        public ?string $format = null,
        public int $visible = 1,
        public int $startdate = 0,
        public int $enddate = 0,
    ) {}

    /**
     * Whether the course is currently visible.
     */
    public function isVisible(): bool
    {
        return $this->visible === 1;
    }

    /**
     * Whether the course has an end date.
     */
    public function hasEndDate(): bool
    {
        return $this->enddate > 0;
    }

    /**
     * Create from a full course entity.
     */
    public static function fromEntity(Course $course): self
    {
        return new self(
            // An entity that was never persisted has no id; the DTO carries 0.
            id: $course->getId() ?? 0,
            fullname: $course->get_fullname(),
            shortname: $course->get_shortname(),
            category: $course->get_category(),
            idnumber: $course->get_idnumber(),
            format: $course->get_format(),
            visible: $course->get_visible(),
            startdate: $course->get_startdate(),
            enddate: $course->get_enddate(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'fullname' => $this->fullname,
            'shortname' => $this->shortname,
            'category' => $this->category,
            'idnumber' => $this->idnumber,
            'format' => $this->format,
            'visible' => $this->visible,
            'startdate' => $this->startdate,
            'enddate' => $this->enddate,
        ];
    }
}
