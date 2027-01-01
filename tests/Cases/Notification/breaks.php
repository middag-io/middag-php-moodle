<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

return [
    'the rules of the framework are not around the mail of Moodle' => [
        'by' => ['n54', 'n55', 'n56'],
        ['src/Runtime/MoodleBootstrap.php', '->setArguments([new Reference(TransportInterface::class), null, $dispatcher]);', '->setArguments([new Reference(MoodleMailTransport::class), null, $dispatcher]);'],
    ],
    'the message goes to who it was written for, and not to who the envelope says' => [
        'by' => ['n54'],
        ['src/Mail/MoodleMailTransport.php', '$recipients = array_values($envelope->getRecipients());', "\$recipients = [new Address('maria@north.example')];"],
    ],
];
