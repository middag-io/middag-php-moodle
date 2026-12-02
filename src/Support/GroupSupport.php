<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Support;

use core\context;
use dml_exception;
use Exception;
use Middag\Framework\Shared\Util\Typing;
use Middag\Moodle\Domain\Group\GroupMemberDto;
use Middag\Moodle\Shared\Util\Debug;
use stdClass;

// File-scope host-library include: runs at autoload, before any test's coverage window.
// @codeCoverageIgnoreStart
global $CFG;

require_once $CFG->dirroot . '/group/lib.php';
// @codeCoverageIgnoreEnd

/**
 * Utility functions for Moodle groups.
 *
 * @api
 */
final class GroupSupport
{
    /**
     * Retrieves groups that a user belongs to within a course.
     *
     * @param int $courseid Course ID
     * @param int $userid   User ID
     *
     * @return array<int, stdClass> list of group records
     */
    public static function getGroups(int $courseid, int $userid): array
    {
        global $DB;

        try {
            $sql = 'SELECT g.*
                      FROM {groups_members} gm
                      JOIN {groups} g ON g.id = gm.groupid
                     WHERE g.courseid = :courseid AND gm.userid = :userid';

            return $DB->get_records_sql($sql, ['courseid' => $courseid, 'userid' => $userid]);
        } catch (dml_exception $dmlexception) {
            Debug::traceException($dmlexception);

            return [];
        }
    }

    /**
     * Retrieves options for group selection [name => name].
     *
     * The first entry is the "none" option under key 0. PHP casts a numeric
     * group name to an int key, so keys are not always strings.
     *
     * @param null|context $coursecontext optional course context to filter groups
     *
     * @return array<int|string, string> Map of group name to group name, plus the none option under key 0
     */
    public static function getGroupOptions(?context $coursecontext = null): array
    {
        global $DB;

        try {
            $params = [];
            $where = '';

            if (!is_null($coursecontext)) {
                $where = 'WHERE courseid = :courseid';
                $params['courseid'] = $coursecontext->instanceid;
            }

            $sql = sprintf('SELECT MIN(id) as id, name FROM {groups} %s GROUP BY name ORDER BY name', $where);
            $records = $DB->get_records_sql($sql, $params);
        } catch (Exception $exception) {
            Debug::traceException($exception);
            $records = [];
        }

        $groups = [];
        foreach ($records as $record) {
            $groups[$record->name] = $record->name;
        }
        $groups[0] = '-- ' . LangSupport::getString('none') . ' --';

        return array_reverse($groups, true);
    }

    /**
     * Checks if a specific user is a member of a group.
     *
     * @param int $groupid Group ID
     * @param int $userid  User ID
     *
     * @return bool True if member, false otherwise
     */
    public static function isMember(int $groupid, int $userid): bool
    {
        global $DB;

        try {
            // A factual membership check must be session-independent. Moodle's
            // groups_is_member() scopes visibility to the EXECUTING $USER's
            // moodle/course:viewhiddengroups capability, so it can return false
            // for a real member when the caller (e.g. cron, or an admin acting
            // for a student) lacks it. Query the table directly, like
            // getMembers()/getGroups() do elsewhere in this class.
            return $DB->record_exists('groups_members', ['groupid' => $groupid, 'userid' => $userid]);
        } catch (dml_exception $dmlexception) {
            Debug::traceException($dmlexception);

            return false;
        }
    }

    /**
     * Adds a user to a group.
     *
     * @param int $groupid Group ID
     * @param int $userid  User ID
     *
     * @return bool True on success, false otherwise
     */
    public static function addMember(int $groupid, int $userid): bool
    {
        try {
            return groups_add_member($groupid, $userid);
        } catch (Exception $exception) {
            Debug::traceException($exception);

            return false;
        }
    }

    /**
     * Creates a new group in a course.
     *
     * @param int    $courseid    Course ID
     * @param string $groupname   Group name
     * @param string $idnumber    optional idnumber
     * @param string $description optional description (HTML)
     *
     * @return null|int the created group ID or null on failure
     */
    public static function createGroup(int $courseid, string $groupname, string $idnumber = '', string $description = ''): ?int
    {
        $group = new stdClass();
        $group->courseid = $courseid;
        $group->name = $groupname;
        $group->idnumber = $idnumber;
        $group->description = $description;
        $group->descriptionformat = FORMAT_HTML;

        try {
            // groups_create_group() throws on a stale courseid (MUST_EXIST) or a
            // duplicate idnumber; honour the documented '?int, null on failure'
            // contract instead of letting it crash direct facade/API callers.
            $groupid = groups_create_group($group);

            return Typing::normalizeId($groupid);
        } catch (Exception $exception) {
            Debug::traceException($exception);

            return null;
        }
    }

    /**
     * Retrieves a group ID by its name within a specific course.
     *
     * @param int    $courseid  Course ID
     * @param string $groupname Group name
     *
     * @return int Group ID, or 0 when no group has that name
     */
    public static function getGroupByName(int $courseid, string $groupname): int
    {
        $id = groups_get_group_by_name($courseid, $groupname);

        return Typing::normalizeIdOrZero($id);
    }

    /**
     * Returns group members as typed DTOs.
     *
     * @return array<int, GroupMemberDto> indexed by user ID
     */
    public static function getMembers(int $groupid): array
    {
        global $DB;

        try {
            $records = $DB->get_records('groups_members', ['groupid' => $groupid]);
            $result = [];

            foreach ($records as $record) {
                $result[(int) $record->userid] = new GroupMemberDto(
                    groupid: (int) $record->groupid,
                    userid: (int) $record->userid,
                    timeadded: (int) $record->timeadded,
                    component: (string) ($record->component ?? ''),
                    itemid: (int) ($record->itemid ?? 0),
                );
            }

            return $result;
        } catch (dml_exception) {
            return [];
        }
    }
}
