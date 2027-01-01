<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use Psr\Log\NullLogger;

return [
    'the work after the commit runs also when it was undone' => [
        'by' => ['s14'],
        ['src/Database/TransactionManager.php', "            \$queue?->rollback();\n\n            if (!\$outermost) {\n                FirstFailure::keep(\$DB, \$throwable);\n            }\n\n            // Cast", "            \$queue?->commit();\n\n            if (!\$outermost) {\n                FirstFailure::keep(\$DB, \$throwable);\n            }\n\n            // Cast"],
    ],
    'what failed is committed' => [
        'by' => ['s03', 's14'],
        ['src/Database/TransactionManager.php', "                \$transaction->rollback(\$cast_e);\n            } catch (Exception) {\n                // Intentionally suppressed: Moodle rollback may", "                \$transaction->allow_commit();\n            } catch (Exception) {\n                // Intentionally suppressed: Moodle rollback may"],
    ],
    'the work after the commit that failed is not told' => [
        'by' => ['s14'],
        ['src/Database/AfterCommit.php', 'new AfterCommitQueue(ErrorLogLogger::filtered())', 'new AfterCommitQueue(new \\' . NullLogger::class . '())'],
    ],
];
