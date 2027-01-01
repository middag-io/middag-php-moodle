<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Domain\User;

use core\exception\moodle_exception;
use Middag\Moodle\Domain\User\Contract\UserServiceInterface;
use Middag\Moodle\Support\UserSupport;
use stdClass;

/**
 * User Service.
 *
 * Provides orchestration logic for user lifecycle operations (create, update, delete).
 * Applies sensible defaults and validation before delegating to the Support layer.
 *
 * For simple user lookups (get_user, get_user_by_email, etc.) and profile field
 * operations, use the Support layer directly:
 *
 * @see UserSupport
 *
 * @api
 *
 * @see UserServiceInterface
 */
final class UserService implements UserServiceInterface
{
    /**
     * Create a new Moodle user with sensible defaults.
     *
     * Applies default values for auth, confirmed, and mnethostid if not provided,
     * then delegates to the Support layer.
     *
     * @param stdClass $userobj        Object containing user properties (username, email, etc)
     * @param bool     $updatepassword The password of the object is plain: check it against the site policy and hash it. False: it is stored as it is, for a hash that is ready
     * @param bool     $nologin        If true, user cannot login
     * @param bool     $notify         Fire `\core\event\user_created`, so that other plugins react to the new account
     *
     * @return int New User ID
     */
    public function createUser(stdClass $userobj, bool $updatepassword = true, bool $nologin = false, bool $notify = false): int
    {
        if ($nologin) {
            $userobj->auth = 'nologin';
        }

        // With `$notify`, other plugins are told as Moodle does it: after the
        // profile fields are saved, so who reads them finds them.
        if ($notify) {
            $id = UserSupport::createUser($userobj, $updatepassword, false);
            UserSupport::notifyCreated($id);

            return $id;
        }

        // The third argument of the Support layer says whether to fire the
        // event: `$nologin` goes on firing it, as before.
        return UserSupport::createUser($userobj, $updatepassword, $nologin);
    }

    /**
     * Update an existing Moodle user with validation.
     *
     * Validates that the user ID is present before delegating to Support.
     *
     * @param stdClass $userobj        Object with at least 'id' property
     * @param bool     $updatepassword Hash password if changed
     * @param bool     $triggerevent   Fire \core\event\user_updated
     *
     * @return bool True on success
     *
     * @throws moodle_exception If user ID is missing
     */
    public function updateUser(stdClass $userobj, bool $updatepassword = true, bool $triggerevent = true): bool
    {
        if (empty($userobj->id)) {
            throw new moodle_exception('missingparam', 'error', '', 'id');
        }

        // Delegate to Moodle Support (Wrapper)
        UserSupport::updateUser($userobj, $updatepassword, $triggerevent);

        return true;
    }

    /**
     * Delete (soft-delete) a user with existence check.
     *
     * Verifies the user exists before attempting deletion.
     *
     * @param int $userid
     *
     * @return bool True on success, false if user not found
     */
    public function deleteUser(int $userid): bool
    {
        $user = UserSupport::getUser($userid);
        if (!$user instanceof User) {
            return false;
        }

        // Delegate to Moodle Support (Wrapper)
        return UserSupport::deleteUser($user->toRecord());
    }
}
