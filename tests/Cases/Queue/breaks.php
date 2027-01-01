<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

$task = 'src/Bus/AbstractMessengerAdhocTask.php';

return [
    'what cannot be read is not kept' => [
        'by' => ['q51'],
        [$task, '$rows->keep($this->get_custom_data_as_string(), $transport);', ''],
    ],
    'the work that is tried again does not go to the queue' => [
        'by' => ['q47'],
        ['src/Bus/MoodleAdhocTransport.php', 'if (!$this->adhocService->queue($task)) {', 'if (false) {'],
    ],
    'nobody is told that a lost work runs again' => [
        'by' => ['aLostWorkIsToldOnceWhenItRunsAgain'],
        ['src/Bus/LostDelivery.php', '        $logger->warning(', '        sprintf('],
    ],
    'a lost work is told each time that it runs again' => [
        'by' => ['aLostWorkIsToldOnceWhenItRunsAgain'],
        ['src/Bus/LostDelivery.php', ' || $delay > self::FIRST_DELAY', ''],
    ],
];
