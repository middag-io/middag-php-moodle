<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

$authenticator = 'src/Http/Security/MoodleAuthenticator.php';

return [
    'the permission of the person is not asked' => [
        ['src/Security/MoodleCapabilityChecker.php', 'return CapabilitySupport::has($capability, $context) === true;', 'return true;'],
    ],
    'the sessions of a person do not end' => [
        'by' => ['s05'],
        [$authenticator, 'manager::destroy_user_sessions((int) $userId, $keepCurrent ? (session_id() ?: null) : null);', ''],
    ],
    'a write of our screen needs no token' => [
        'by' => ['s06'],
        ['src/Http/Security/MoodleSesskeyVerifier.php', '$values = parent::candidates($request);', '$values = [...parent::candidates($request), self::sessionKey()];'],
    ],
    'a token that Moodle does not know opens' => [
        'by' => ['a10'],
        [$authenticator, "} catch (webservice_access_exception) {\n            return [false, null];", "} catch (webservice_access_exception) {\n            return [true, null];"],
        [$authenticator, 'if (\in_array($moodleException->errorcode, self::TOKEN_REFUSALS, true)) {
                return [false, null];', 'if (\in_array($moodleException->errorcode, self::TOKEN_REFUSALS, true)) {
                return [true, null];'],
    ],
    'the page that was asked is forgotten' => [
        'by' => ['aPersonComesBackToThePageThatWasAsked'],
        ['src/Http/Security/MoodleLoginPolicy.php', '$session->wantsurl = RequestOrigin::origin() . $localTarget;', ''],
    ],
];
