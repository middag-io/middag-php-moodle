<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\DatabaseRows;

use Middag\Framework\Database\Attribute\Column;
use Middag\Framework\Database\Attribute\Index;
use Middag\Framework\Database\Attribute\Key;
use Middag\Framework\Database\Attribute\Table;
use Middag\Moodle\Tests\Cases\Host\CaseModel;

/** The name that a case gives to a row is `ref`, and an amount is a whole number of cents, in the exact type of the library. */
#[Table('local_cases_document')]
#[Column('id', 'int', length: 10, notnull: true, sequence: true)]
#[Column('ref', 'varchar', length: 20, notnull: true)]
#[Column('customer', 'varchar', length: 20, notnull: true)]
#[Column('title', 'varchar', length: 100, notnull: true)]
#[Column('code', 'varchar', length: 20)]
#[Column('amount', 'decimal', length: 18, decimals: 0)]
#[Column('currency', 'varchar', length: 3)]
#[Key('primary', ['id'], name: 'primary')]
#[Index('customer_code', ['customer', 'code'], unique: true)]
final class Document extends CaseModel
{
    protected string $table = 'document';

    protected array $guarded = [];

    protected array $casts = ['amount' => 'decimal:0'];
}
