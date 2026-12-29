<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

$mail = 'src/Mail/MoodleMailTransport.php';

return [
    'a message that Moodle did not send ends as sent' => [
        'by' => ['m02', 'm03'],
        [$mail, 'if (!$sent) {', 'if (false) {'],
    ],
    'who was not reached is said to be refused' => [
        'by' => ['m02', 'm03'],
        [$mail, "                    [],\n                    array_slice(\$recipients, 0, \$index),\n                    array_slice(\$recipients, \$index),", "                    array_slice(\$recipients, \$index),\n                    array_slice(\$recipients, 0, \$index),\n                    [],"],
    ],
    'the second file is left out' => [
        'by' => ['m11'],
        [$mail, 'if (count($parts) > 1) {', 'if (false) {'],
    ],
    'the rules of the framework are not around the mail of Moodle' => [
        'by' => ['m12', 'm16'],
        ['src/Runtime/MoodleBootstrap.php', '->setArguments([new Reference(TransportInterface::class), null, $dispatcher]);', '->setArguments([new Reference(MoodleMailTransport::class), null, $dispatcher]);'],
    ],
];
