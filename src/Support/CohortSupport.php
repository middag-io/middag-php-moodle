<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Support;

use core\context\system as context_system;
use dml_exception;
use Middag\Framework\Shared\Util\Typing;
use Middag\Moodle\Domain\Group\Cohort;
use Middag\Moodle\Domain\Group\CohortMemberDto;
use Middag\Moodle\Shared\Util\Debug;
use stdClass;

// File-scope host-library include: runs at autoload, before any test's coverage window.
// @codeCoverageIgnoreStart
global $CFG;

require_once $CFG->dirroot . '/cohort/lib.php';
// @codeCoverageIgnoreEnd

/**
 * Utility functions for Moodle cohorts.
 *
 * @api
 */
final class CohortSupport
{
    /**
     * Retrieves cohorts for a given context with pagination and optional search.
     *
     * @param int    $contextid Context ID
     * @param int    $page      page number (0-based)
     * @param int    $perpage   items per page
     * @param string $search    optional search term
     *
     * @return array<string, mixed> the keyed structure cohort_get_cohorts() returns across the
     *                              supported version range: 'cohorts' (list of cohort objects),
     *                              'totalcohorts' (int) and 'allcohorts' (int) — NOT a flat list.
     *                              Use {@see getCohortsWithTotal()} for a normalised result, or
     *                              read the 'cohorts' key directly.
     */
    public static function getCohorts(int $contextid, int $page = 0, int $perpage = 25, string $search = ''): array
    {
        return cohort_get_cohorts($contextid, $page, $perpage, $search);
    }

    /**
     * Retrieves cohorts with normalization and total count.
     *
     * Some Moodle versions return an associative array with keys like 'cohorts' and 'totalcohorts'.
     * This method abstracts that variation and always returns a normalized structure.
     *
     * @param int    $contextid Context ID
     * @param int    $page      page number (0-based)
     * @param int    $perpage   items per page
     * @param string $search    optional search term
     *
     * @return array{items: array<int, Cohort>, total: int} normalized items and total count
     */
    public static function getCohortsWithTotal(int $contextid, int $page = 0, int $perpage = 25, string $search = ''): array
    {
        $raw = self::getCohorts($contextid, $page, $perpage, $search);

        // cohort_get_cohorts() returns the keyed structure; keep the plain-list
        // handling as a defensive fallback for any non-conforming host.
        if (array_key_exists('cohorts', $raw) && array_key_exists('totalcohorts', $raw)) {
            $cohorts = $raw['cohorts'] ?? [];
            $items = is_array($cohorts) ? $cohorts : [];
            $total = Typing::toInt($raw['totalcohorts'] ?? count($items)) ?? count($items);
        } else {
            $items = $raw;
            $total = count($items);
        }

        // Normalize items to entities.
        $normalized = [];
        foreach ($items as $it) {
            if (is_object($it)) {
                $normalized[] = Cohort::fromRecord((array) $it);
            }
        }

        return [
            'items' => $normalized,
            'total' => $total,
        ];
    }

    /**
     * Retrieves all visible cohorts as an options list [id => name].
     *
     * @return array<int, string> Map of cohort ID to cohort name
     */
    public static function getAll(): array
    {
        global $DB;

        try {
            $cohorts = $DB->get_records('cohort', ['visible' => 1]);
        } catch (dml_exception $dmlexception) {
            Debug::traceException($dmlexception);
            $cohorts = [];
        }
        $options = [];
        foreach ($cohorts as $cohort) {
            $id = Typing::toInt($cohort->id);

            // A record with no usable id would land on the '' key: skip it.
            if ($id === null) {
                continue;
            }

            $options[$id] = Typing::toString($cohort->name);
        }

        return $options;
    }

    /**
     * Creates a new cohort if a cohort with the given idnumber does not exist.
     *
     * @param string $name     The name of the cohort to create
     * @param string $idnumber The unique identifier for the cohort
     */
    public static function createCohort(string $name, string $idnumber): void
    {
        global $DB;

        if (!$DB->record_exists('cohort', ['idnumber' => $idnumber])) {
            $cohort = new stdClass();
            $cohort->idnumber = $idnumber;
            $cohort->name = $name;
            $cohort->contextid = context_system::instance()->id;

            cohort_add_cohort($cohort);
        }
    }

    /**
     * Returns cohort members as typed DTOs.
     *
     * @return array<int, CohortMemberDto> indexed by user ID
     */
    public static function getMembers(int $cohortid): array
    {
        global $DB;

        try {
            $records = $DB->get_records('cohort_members', ['cohortid' => $cohortid]);
            $result = [];

            foreach ($records as $record) {
                $result[(int) $record->userid] = new CohortMemberDto(
                    cohortid: (int) $record->cohortid,
                    userid: (int) $record->userid,
                    timeadded: (int) $record->timeadded,
                );
            }

            return $result;
        } catch (dml_exception $dmlexception) {
            // Trace like getAll() does: a DB error must be observable, not
            // silently indistinguishable from a cohort that has zero members
            // (a caller reconciling membership would treat it as authoritative).
            Debug::traceException($dmlexception);

            return [];
        }
    }
}
