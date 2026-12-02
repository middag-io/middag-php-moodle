<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Domain\Backup\Contract;

/**
 * Backup/restore steps provider for code that manages its own storage.
 *
 * An implementation describes the backup and restore steps of its data for
 * the Moodle .mbz flow. This adapter does not discover implementations nor
 * add their steps to a backup: the host plugin that owns the backup wiring
 * does.
 *
 * @internal
 */
interface BackupStepsProviderInterface
{
    /**
     * Return backup steps for this provider's data.
     *
     * @return array list of backup_step instances
     */
    public function getBackupSteps(): array;

    /**
     * Return restore steps for this provider's data.
     *
     * @return array list of restore_step instances
     */
    public function getRestoreSteps(): array;
}
