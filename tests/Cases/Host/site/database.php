<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// Waits for the server of the database, and gives it the collation that Moodle asks for.

for ($tries = 0;; ++$tries) {
    try {
        if (getenv('DB_TYPE') === 'pgsql') {
            pg_connect('host=database dbname=moodle user=moodle password=moodle') ?: throw new RuntimeException('It does not answer.');
        } else {
            (new mysqli('database', 'moodle', 'moodle', 'moodle'))->query('ALTER DATABASE moodle CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }

        exit(0);
    } catch (Throwable $exception) {
        if ($tries === 120) {
            throw $exception;
        }

        usleep(500_000);
    }
}
