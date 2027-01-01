<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Privacy;

use context;
use core_privacy\local\request\writer;
use Middag\Framework\Filesystem\Contract\OpenFileInterface;
use Middag\Framework\Privacy\PersonalData;
use Middag\Framework\Privacy\StoredMessagesPlace;
use Throwable;

/**
 * The places of personal data of the framework, driven by Moodle's privacy
 * tool. A place knows a person and no context, so it is reached through the
 * user context of that person only.
 *
 * A place that fails does not stop the others: the first failure is thrown
 * after all of them ran.
 *
 * @internal
 */
final readonly class PersonalPlaces
{
    /** The folder of an export where the places write. */
    private const string AREA = 'personaldata';

    /** Items of one file of the export, so memory does not grow with the place. */
    private const int PAGE = 500;

    /**
     * Moodle has no place to say what an erasure keeps, so the export says it.
     * By the value of the framework's `StoredMessageKept`, which may gain one in a
     * MINOR: a reason that is not here is exported with no explanation.
     */
    private const array BECAUSE = [
        'only_sent' => 'This message stays after a request to delete your data: you only sent it, and what it carries may be about another person.',
        'queued' => 'This message stays after a request to delete your data while it waits to run. It is gone when it runs. If it fails, a new request deletes it.',
        'retrying' => 'This message stays after a request to delete your data while it is being repeated. It is gone when that works. If it fails, a new request deletes it.',
    ];

    public function __construct(private PersonalData $data) {}

    public function any(): bool
    {
        return $this->data->names() !== [];
    }

    /**
     * The person of a user context, or null for every other context.
     */
    public static function personOf(object $context): ?int
    {
        if ((int) ($context->contextlevel ?? 0) !== CONTEXT_USER) {
            return null;
        }

        $person = (int) ($context->instanceid ?? 0);

        return $person > 0 ? $person : null;
    }

    /**
     * @throws Throwable the first failure, after every place was asked
     */
    public function export(int $person, context $context): void
    {
        $failure = null;

        foreach ($this->data->names() as $place) {
            try {
                $this->exportPlace($place, $person, $context);
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        }

        if ($failure instanceof Throwable) {
            throw $failure;
        }
    }

    /**
     * @throws Throwable the first failure, after every place was asked
     */
    public function erase(int $person): void
    {
        $failure = null;

        foreach ($this->data->names() as $place) {
            try {
                $this->data->eraseFrom($place, $person);
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        }

        if ($failure instanceof Throwable) {
            throw $failure;
        }
    }

    private function exportPlace(string $place, int $person, context $context): void
    {
        $items = [];
        $page = 1;
        $files = 0;

        foreach ($this->data->exportFrom($place, $person) as $item) {
            foreach ($item as $field => $value) {
                $item[$field] = $this->value($value, $place, $context, $files);
            }

            $because = self::BECAUSE[(string) ($item['kept_after_erasure'] ?? '')] ?? null;

            if ($place === StoredMessagesPlace::name() && $because !== null) {
                $item['kept_because'] = $because;
            }

            $items[] = $item;

            if (count($items) === self::PAGE) {
                $this->write($context, $place, $page++, $items);
                $items = [];
            }
        }

        if ($items !== []) {
            $this->write($context, $place, $page, $items);
        }
    }

    /**
     * A file goes to the export as a file, and its name stays in the item.
     */
    private function value(mixed $value, string $place, context $context, int &$files): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $inner) {
                $value[$key] = $this->value($inner, $place, $context, $files);
            }

            return $value;
        }

        if (!$value instanceof OpenFileInterface) {
            return $value;
        }

        $name = 'file-' . ++$files;

        try {
            $content = '';

            foreach ($value->pieces() as $piece) {
                $content .= $piece;
            }

            writer::with_context($context)->export_custom_file([self::AREA, $place], $name, $content);
        } finally {
            $value->close();
        }

        return $name;
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function write(context $context, string $place, int $page, array $items): void
    {
        writer::with_context($context)->export_data([self::AREA, $place, (string) $page], (object) ['items' => $items]);
    }
}
