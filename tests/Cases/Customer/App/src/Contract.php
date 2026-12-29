<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Customer\App\src;

use Middag\Framework\Persistence\Relation\HasMany;
use Middag\Framework\Persistence\Scope\ScopedBy;
use Middag\Framework\Tests\Cases\Customer\App\src\CustomerScope;
use Middag\Moodle\Tests\Cases\Host\CaseModel;

#[ScopedBy(CustomerScope::class)]
final class Contract extends CaseModel
{
    protected string $table = 'contract';

    protected array $guarded = [];

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'contract');
    }
}
