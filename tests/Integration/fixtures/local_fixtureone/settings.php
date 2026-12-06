<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use Middag\Moodle\Settings\Page;
use Middag\Moodle\Settings\SettingsNamingPolicy;
use Middag\Moodle\Settings\SettingsResolver;
use Middag\Moodle\Settings\Type\Checkbox;
use Middag\Moodle\Settings\Type\Text;

// The fixture's admin settings, declared with the typed classes and turned
// into a Moodle settings page by the resolver under the product's own key
// prefix. It boots no kernel.

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

require_once __DIR__ . '/lib.php';

if ($hassiteconfig) {
    $resolver = new SettingsResolver(new SettingsNamingPolicy('fixtureone_'));
    $declared = [
        new Page('general', settings: [
            new Text('greeting', 'hello'),
            new Checkbox('enabled', '1'),
        ]),
    ];

    foreach ($resolver->resolveExtensionPages('core', $declared, 'local_fixtureone') as $page) {
        $ADMIN->add('localplugins', $page);
    }
}
