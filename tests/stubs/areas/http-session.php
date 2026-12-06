<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

/*
 * Moodle's notification queue for the session and flash tests.
 *
 * As lib/classes/notification.php does, add() appends to
 * $SESSION->notifications and fetch() returns the queue as
 * core\output\notification objects and clears it. Guarded with
 * !class_exists so the file is order-independent.
 */

namespace core;

use core\output\notification as notification_message;
use stdClass;

if (!class_exists('core\notification', false)) {
    class notification
    {
        public const SUCCESS = 'success';

        public const WARNING = 'warning';

        public const INFO = 'info';

        public const ERROR = 'error';

        public static function add(string $message, ?string $level = null): void
        {
            global $SESSION;

            $SESSION ??= new stdClass();
            $SESSION->notifications ??= [];
            $SESSION->notifications[] = (object) ['message' => $message, 'type' => $level ?? self::ERROR];
        }

        /**
         * @return list<notification_message>
         */
        public static function fetch(): array
        {
            global $SESSION;

            if (!isset($SESSION->notifications)) {
                return [];
            }

            $queued = $SESSION->notifications;
            unset($SESSION->notifications);

            $messages = [];

            foreach ($queued as $notification) {
                $messages[] = new notification_message($notification->message, $notification->type);
            }

            return $messages;
        }
    }
}
