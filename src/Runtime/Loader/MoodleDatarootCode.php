<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime\Loader;

use Middag\Moodle\Support\ConfigSupport;

/**
 * Whether a file of code in the root of `moodledata` may run, and the bytes
 * that were checked.
 *
 * The site's own process writes in that folder, so a file there runs only when
 * whoever administers turned it on. Both settings are read on every call, with
 * `get_config()`, so `$CFG->forced_plugin_settings` wins over the screen:
 *
 *   - `dataroot_hookfiles`: `1` turns the place on; off by default;
 *   - `dataroot_hash_{file name without .php}`: optional SHA-256 of the file;
 *     when said, a file with another content does not run.
 *
 * @internal
 */
final readonly class MoodleDatarootCode
{
    public const string SWITCH = 'dataroot_hookfiles';

    public const string HASH_PREFIX = 'dataroot_hash_';

    public const string OFF = 'off';

    public const string UNREADABLE = 'unreadable';

    public const string CHANGED = 'changed';

    public const string UNPINNED = 'unpinned';

    public const string PINNED = 'pinned';

    private function __construct(
        public string $state,
        public string $hash,
        public string $content,
    ) {}

    public static function inspect(string $component, string $path): self
    {
        $content = @file_get_contents($path);
        $switch = ConfigSupport::get($component, self::SWITCH);
        $pinned = ConfigSupport::get($component, self::HASH_PREFIX . basename($path, '.php'));

        if ($content === false) {
            return new self(self::UNREADABLE, '', '');
        }

        $hash = hash('sha256', $content);

        // ConfigSupport answers false when the read failed, and null when the
        // setting is not there: a failed read never opens the place.
        if ($pinned === false) {
            return new self(self::UNREADABLE, $hash, '');
        }

        if (!in_array($switch, [true, 1, '1'], true)) {
            return new self(self::OFF, $hash, '');
        }

        $pinned = strtolower(trim((string) $pinned));

        return match (true) {
            $pinned === '' => new self(self::UNPINNED, $hash, $content),
            hash_equals($pinned, $hash) => new self(self::PINNED, $hash, $content),
            default => new self(self::CHANGED, $hash, ''),
        };
    }

    public function mayRun(): bool
    {
        return $this->state === self::PINNED || $this->state === self::UNPINNED;
    }
}
