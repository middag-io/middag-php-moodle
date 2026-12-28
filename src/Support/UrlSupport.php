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

use core\exception\moodle_exception;
use core\url as moodle_url;
use Exception;
use Middag\Moodle\Shared\Util\Debug;

/**
 * Utility functions for Moodle URLs and redirection.
 *
 * Provides a centralized interface for creating Moodle URLs with proper
 * error handling and consistent parameter management.
 *
 * @api
 */
final class UrlSupport
{
    /**
     * Safely creates a Moodle URL object.
     *
     * @param moodle_url|string $url        URL path or moodle_url object
     * @param null|array        $params     optional query parameters
     * @param null|string       $anchor     optional anchor fragment
     * @param int               $strictness Moodle strictness constant (IGNORE_MISSING, IGNORE_MULTIPLE, MUST_EXIST)
     *
     * @return moodle_url generated URL object
     *
     * @throws moodle_exception If strictness is MUST_EXIST and URL creation fails
     */
    public static function get(
        moodle_url|string $url,
        ?array $params = null,
        ?string $anchor = null,
        int $strictness = IGNORE_MISSING
    ): moodle_url {
        // Collapse repeated slashes in the path, but NOT the scheme separator:
        // a plain '#/+#' turns 'https://host/x' into 'https:/host/x', which
        // parse_url reads as a hostless path and moodle_url then rejects (get()
        // would silently fall back to the site home). The negative lookbehind
        // leaves '://' intact.
        if (is_string($url)) {
            $url = preg_replace('#(?<!:)/{2,}#', '/', $url);
        }

        try {
            return new moodle_url($url, $params ?? [], $anchor);
        } catch (moodle_exception $moodleexception) {
            // If MUST_EXIST, re-throw the exception
            if ($strictness === MUST_EXIST) {
                throw $moodleexception;
            }

            // Log the error for debugging
            Debug::traceException($moodleexception);
        }

        // Fallback to home page if IGNORE_MISSING
        return self::home();
    }

    /**
     * Retrieves a course view URL.
     *
     * @param int         $courseid Course ID
     * @param array       $params   Additional query parameters
     * @param null|string $anchor   optional anchor fragment
     *
     * @return moodle_url Course URL
     */
    public static function course(int $courseid, array $params = [], ?string $anchor = null): moodle_url
    {
        $path = '/course/view.php';
        $urlparams = $params + ['id' => $courseid];

        return self::get($path, $urlparams, $anchor);
    }

    /**
     * Retrieves a course module (activity) URL.
     *
     * @param int         $cmid   Course Module ID (cmid)
     * @param string      $type   the activity type, such as `quiz`: each has its own page
     * @param array       $params Additional query parameters
     * @param null|string $anchor optional anchor fragment
     *
     * @return moodle_url Module URL
     */
    public static function module(int $cmid, string $type, array $params = [], ?string $anchor = null): moodle_url
    {
        $path = '/mod/' . preg_replace('/[^a-z0-9_]/', '', $type) . '/view.php';
        $urlparams = $params + ['id' => $cmid];

        return self::get($path, $urlparams, $anchor);
    }

    /**
     * Retrieves a user profile URL.
     *
     * @param int         $userid   User ID
     * @param null|int    $courseid Optional course context ID
     * @param array       $params   Additional query parameters
     * @param null|string $anchor   optional anchor fragment
     *
     * @return moodle_url user profile URL
     */
    public static function userProfile(
        int $userid,
        ?int $courseid = null,
        array $params = [],
        ?string $anchor = null
    ): moodle_url {
        $path = '/user/profile.php';
        $urlparams = $params + ['id' => $userid];

        if ($courseid !== null) {
            $urlparams['course'] = $courseid;
        }

        return self::get($path, $urlparams, $anchor);
    }

    /**
     * Retrieves a pluginfile URL for serving files.
     *
     * This is the proper way to generate URLs for files stored in Moodle's file storage.
     *
     * @param int         $contextid     Context ID
     * @param string      $component     Component name (e.g., 'local_example')
     * @param string      $filearea      File area name
     * @param int         $itemid        Item ID
     * @param string      $filepath      File path (e.g., '/')
     * @param string      $filename      File name
     * @param bool        $forcedownload false asks to show the file in the page, and true, the default, to download it; the callback that serves the file has the last word
     * @param null|string $preview       Preview mode ('thumb', 'tinyicon', 'bigicon')
     *
     * @return moodle_url pluginfile URL
     */
    public static function pluginfile(
        int $contextid,
        string $component,
        string $filearea,
        int $itemid,
        string $filepath,
        string $filename,
        bool $forcedownload = true,
        ?string $preview = null
    ): moodle_url {
        // A `#`, `?` or `%` of a name is part of the name, not of the address.
        $encoded = implode('/', array_map(rawurlencode(...), explode('/', $filepath . $filename)));
        $path = sprintf('/pluginfile.php/%d/%s/%s/%d%s', $contextid, $component, $filearea, $itemid, $encoded);

        $params = [];

        if ($forcedownload) {
            $params['forcedownload'] = 1;
        }

        if ($preview !== null) {
            $params['preview'] = $preview;
        }

        return self::get($path, $params);
    }

    /**
     * Retrieves a component image URL from the theme.
     *
     * @param string $imagename Image file name (without extension)
     * @param string $component Component name
     *
     * @return moodle_url image URL
     *
     * @throws Exception if image retrieval fails
     */
    public static function imageUrl(string $imagename, string $component): moodle_url
    {
        global $OUTPUT;

        try {
            return $OUTPUT->image_url($imagename, $component);
        } catch (Exception $exception) {
            Debug::traceException($exception);

            throw $exception;
        }
    }

    /**
     * Retrieves a Moodle admin settings page URL.
     *
     * @param string      $section Settings section name
     * @param array       $params  Additional query parameters
     * @param null|string $anchor  optional anchor fragment
     *
     * @return moodle_url admin settings URL
     */
    public static function adminSettings(string $section, array $params = [], ?string $anchor = null): moodle_url
    {
        $path = '/admin/settings.php';
        $urlparams = $params + ['section' => $section];

        return self::get($path, $urlparams, $anchor);
    }

    /**
     * Retrieves the site home page URL.
     *
     * @param array       $params Additional query parameters
     * @param null|string $anchor optional anchor fragment
     *
     * @return moodle_url home page URL
     */
    public static function home(array $params = [], ?string $anchor = null): moodle_url
    {
        return self::get('/', $params, $anchor);
    }

    /**
     * Retrieves the user dashboard URL.
     *
     * @param array       $params Additional query parameters
     * @param null|string $anchor optional anchor fragment
     *
     * @return moodle_url dashboard URL
     */
    public static function dashboard(array $params = [], ?string $anchor = null): moodle_url
    {
        return self::get('/my/', $params, $anchor);
    }

    /**
     * Retrieves a grade report URL.
     *
     * @param int         $courseid Course ID
     * @param string      $report   Report type (e.g., 'user', 'grader')
     * @param array       $params   Additional query parameters
     * @param null|string $anchor   optional anchor fragment
     *
     * @return moodle_url grade report URL
     */
    public static function gradeReport(
        int $courseid,
        string $report = 'user',
        array $params = [],
        ?string $anchor = null
    ): moodle_url {
        $path = sprintf('/grade/report/%s/index.php', $report);
        $urlparams = $params + ['id' => $courseid];

        return self::get($path, $urlparams, $anchor);
    }

    /**
     * Converts a relative URL to an absolute URL.
     *
     * @param string $relativeurl Relative URL path
     *
     * @return string Absolute URL
     */
    public static function toAbsolute(string $relativeurl): string
    {
        global $CFG;

        // Already absolute
        if (str_starts_with($relativeurl, 'http://') || str_starts_with($relativeurl, 'https://')) {
            return $relativeurl;
        }

        // Protocol-relative ('//host/path') points at its own host — the
        // ltrim below would strip both slashes and mislabel it as a local
        // path under wwwroot. Complete it with the site scheme instead.
        if (str_starts_with($relativeurl, '//')) {
            $scheme = parse_url((string) $CFG->wwwroot, PHP_URL_SCHEME) ?? 'https';

            return $scheme . ':' . $relativeurl;
        }

        // Remove leading slash if present
        $relativeurl = ltrim($relativeurl, '/');

        return rtrim($CFG->wwwroot, '/') . '/' . $relativeurl;
    }

    /**
     * Checks if a URL is external to the current Moodle site.
     *
     * @param string $url URL to check
     *
     * @return bool True if external, false if internal
     */
    public static function isExternal(string $url): bool
    {
        global $CFG;

        // A browser reads a backslash as a slash and drops some control
        // characters, so what PHP reads would not be what the browser follows.
        if (preg_match('/[\x00-\x1f\x7f\\\]|^ /', $url) === 1) {
            return true;
        }

        $parsed = parse_url($url);

        // An address that cannot be read leaves the site.
        if ($parsed === false) {
            return true;
        }

        // Only the web is this site: `javascript:` and `data:` may carry its host.
        if (isset($parsed['scheme']) && !in_array(strtolower($parsed['scheme']), ['http', 'https'], true)) {
            return true;
        }

        if (!isset($parsed['host'])) {
            // Only a relative address stays on the site.
            return isset($parsed['scheme']) || str_starts_with($url, '//');
        }

        $sitehost = parse_url($CFG->wwwroot, PHP_URL_HOST);

        // DNS hostnames are case-insensitive (RFC 3986 §3.2.2): a same-site
        // URL with a differently-cased host must not classify as external.
        return strtolower($parsed['host']) !== strtolower((string) $sitehost);
    }

    /**
     * Redirects the user to a specific URL.
     *
     * @param moodle_url|string $url         Destination URL
     * @param string            $message     Optional redirection message
     * @param int               $delay       Delay in seconds before redirection
     * @param string            $messagetype Moodle notification type
     */
    public static function redirect(moodle_url|string $url, string $message = '', int $delay = 0, string $messagetype = 'notifysuccess'): void
    {
        redirect($url, $message, $delay, $messagetype);
    }
}
