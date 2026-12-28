<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Output\Table;

use core\context;
use core_table\sql_table;

/**
 * Abstract base for MIDDAG user list tables.
 *
 * An extension point over Moodle's `sql_table`: it keeps the context that the
 * table is shown in. It defines no column and no query of its own yet.
 *
 * Concrete tables (e.g. plugin `{component}\table\*`) call
 * `parent::__construct()` and then `set_sql()` + `define_columns()` as needed.
 *
 * @api
 */
abstract class UsersTable extends sql_table
{
    public function __construct(string $uniqueid, protected readonly context $context)
    {
        parent::__construct($uniqueid);
    }
}
