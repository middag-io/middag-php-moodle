<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use local_fixtureone\app\HomeController;
use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Moodle\Runtime\HostCallback;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Runtime\MoodleLibraryVersionCheck;

/*
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// Registers the Composer autoloader of the library under test; boots nothing.

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

if (!class_exists(Kernel::class) && is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

// An integration test stands in for another product's vendor directory: the
// dataroot file names an autoload.php that registers a second Composer set.
$mixedset = @file_get_contents($GLOBALS['CFG']->dataroot . '/local_fixtureone.mix');

if (is_string($mixedset) && is_file($mixedset)) {
    require_once $mixedset;
}

/**
 * Serves the fixture's file area `docs`: the product's gate decides, through
 * the kernel, with the requirements of the page's `#[Auth]`, before anything
 * is read; a refusal serves nothing.
 *
 * @param mixed                $course
 * @param mixed                $cm
 * @param context              $context
 * @param string               $filearea
 * @param array<int, string>   $args
 * @param bool                 $forcedownload
 * @param array<string, mixed> $options
 */
function local_fixtureone_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []): bool
{
    if ($filearea !== 'docs' || !$context instanceof context_system) {
        return false;
    }

    $outcome = local_fixtureone\app\Kernel::decideForAction(HomeController::class, 'index');

    if ($outcome !== AccessOutcome::Granted) {
        return false;
    }

    $filename = (string) array_pop($args);
    $itemid = (int) array_shift($args);
    $file = get_file_storage()->get_file($context->id, 'local_fixtureone', 'docs', $itemid, '/', $filename);

    if (!$file instanceof stored_file) {
        return false;
    }

    send_stored_file($file, 0, 0, $forcedownload, $options);

    return true;
}

/**
 * An interface callback Moodle runs while it builds the navigation of a page:
 * it boots the product, and a boot failure answers the neutral value and
 * logs one critical line instead of breaking the page.
 */
function local_fixtureone_extend_navigation(global_navigation $navigation): void
{
    HostCallback::forInterfaceCallback(static fn (): object => local_fixtureone\app\Kernel::container());
}

/**
 * The status check of the product's library versions; it boots nothing.
 *
 * @return list<MoodleLibraryVersionCheck>
 */
function local_fixtureone_status_checks(): array
{
    return [new MoodleLibraryVersionCheck(local_fixtureone\app\Kernel::class)];
}
