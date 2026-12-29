<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// The config.php of the site, copied into it by install.sh.

unset($CFG);
global $CFG;
$CFG = new stdClass();
$CFG->dbtype = getenv('DB_TYPE');
$CFG->dblibrary = 'native';
$CFG->dbhost = 'database';
$CFG->dbname = 'moodle';
$CFG->dbuser = 'moodle';
$CFG->dbpass = 'moodle';
$CFG->prefix = 'mdl_';
$CFG->dboptions = ['dbpersist' => 0, 'dbsocket' => ''] + ($CFG->dbtype === 'pgsql' ? [] : ['dbcollation' => 'utf8mb4_unicode_ci']);
$CFG->wwwroot = 'http://127.0.0.1';
$CFG->smtphosts = 'mail:1025';
$CFG->noreplyaddress = 'noreply@example.com';
$CFG->dataroot = '/moodledata';
$CFG->admin = 'admin';
$CFG->directorypermissions = 02777;
$CFG->debug = E_ALL;
$CFG->debugdisplay = 0;
@ini_set('log_errors', '1');
@ini_set('error_log', '/moodledata/php-error.log');

// A test changes the settings of the site for its own requests and processes.
$change = @include '/moodledata/cases-config.php';

if ($change instanceof Closure) {
    $change($CFG);
}

require_once is_file(__DIR__ . '/lib/setup.php') ? __DIR__ . '/lib/setup.php' : __DIR__ . '/public/lib/setup.php';
