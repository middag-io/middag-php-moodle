<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

$pool = 'src/Cache/MoodleMucAdapter.php';

return [
    'an entry has no period' => [
        'by' => ['k04', 'k16', 'k17', 'k33'],
        [$pool, 'if ($expires > 0 && $expires <= $this->now()) {', 'if (false) {'],
    ],
    'an entry lasts longer than was asked' => [
        'by' => ['k31'],
        [$pool, '$expires = $lifetime > 0 ? $this->now() + $lifetime : 0;', '$expires = $lifetime > 0 ? $this->now() + 2 * $lifetime : 0;'],
    ],
    'an entry lasts half of what was asked' => [
        'by' => ['k31'],
        [$pool, '$expires = $lifetime > 0 ? $this->now() + $lifetime : 0;', '$expires = $lifetime > 0 ? $this->now() + intdiv($lifetime, 2) : 0;'],
    ],
    'the time is the one of the machine' => [
        'by' => ['k04'],
        [$pool, '$this->clock instanceof ClockInterface ? $this->clock->now()->getTimestamp() : time()', 'time()'],
    ],
    'the clearing does not reach the area' => [
        'by' => ['k02'],
        [$pool, "'' === \$namespace && (bool) \$this->area()->purge()", 'true'],
    ],
    'an entry that is cleared stays in the area' => [
        'by' => ['k15'],
        [$pool, "        foreach (\$ids as \$id) {\n            \$area->delete(\$this->key((string) \$id));\n        }\n", ''],
    ],
    'every entry has the same key' => [
        'by' => ['k09', 'k12', 'k21', 'k25'],
        [$pool, "return hash('sha256', \$id);", "return hash('sha256', '');"],
    ],
    'the transaction of Moodle is not seen' => [
        'by' => ['k13', 'k14'],
        ['src/Runtime/MoodleBootstrap.php', "        \$builder->register(AfterCommitQueue::class, AfterCommitQueue::class)\n            ->setFactory([AfterCommit::class, 'queue'])\n            ->setArguments([new Reference(moodle_database::class)]);", '        $builder->register(AfterCommitQueue::class, AfterCommitQueue::class)->setArguments([new Reference(LoggerInterface::class)]);'],
    ],
];
