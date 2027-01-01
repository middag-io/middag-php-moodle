<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use context_course;
use context_system;
use RuntimeException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Records each run of a fixture command in the plugin's config, so a
 * test in another process reads which user it ran as and how many times.
 */
final readonly class FixtureCommandHandler
{
    public function __construct(private string $component) {}

    public function __invoke(FixtureCommand $command): void
    {
        global $USER;

        $previous = self::runs($this->component, $command->marker);
        $previous[] = (int) ($USER->id ?? 0);
        set_config('run_' . $command->marker, json_encode($previous, JSON_THROW_ON_ERROR), $this->component);

        // A marker that starts with "capcheck" records whether the handler
        // holds the site configuration capability, an administrator's.
        if (str_starts_with($command->marker, 'capcheck')) {
            set_config('cap_' . $command->marker, has_capability('moodle/site:config', context_system::instance()) ? '1' : '0', $this->component);
        }

        // A marker that starts with "courses" records, for each course named in
        // the plugin's config, whether the handler may change its activities,
        // and who Moodle says is acting.
        if (str_starts_with($command->marker, 'courses')) {
            $seen = ['actor' => (int) ($USER->realuser ?? 0)];

            foreach (json_decode((string) get_config($this->component, 'ask_' . $command->marker), true, flags: JSON_THROW_ON_ERROR) as $course) {
                $seen['course_' . $course] = has_capability('moodle/course:manageactivities', context_course::instance((int) $course));
            }

            set_config('seen_' . $command->marker, json_encode($seen, JSON_THROW_ON_ERROR), $this->component);
        }

        // A marker that starts with "mail" sends one, as a plugin does.
        if (str_starts_with($command->marker, 'mail')) {
            $mailer = ('\\' . $this->component . '\app\Kernel')::get(MailerInterface::class);
            assert($mailer instanceof MailerInterface);
            $mailer->send(self::email());
        }

        // A marker that starts with "failonce" fails its first run, so Symfony
        // retries it through the transport.
        if (str_starts_with($command->marker, 'failonce') && count($previous) === 1) {
            throw new RuntimeException('the first run of ' . $command->marker . ' fails');
        }

        // A marker that starts with "failalways" fails every run, so it ends
        // in the failure transport once Symfony's retries are spent.
        if (str_starts_with($command->marker, 'failalways')) {
            throw new RuntimeException('every run of ' . $command->marker . ' fails');
        }
    }

    public static function email(): Email
    {
        return (new Email())->from('sender@example.org')->to('jane@example.org')->subject('Hello')->text('Plain text');
    }

    /**
     * The user ids of every run of the marker, in order.
     *
     * @return list<int>
     */
    public static function runs(string $component, string $marker): array
    {
        global $DB;

        // Read the table, not get_config(): cron writes in another process,
        // and this process keeps the plugin config it already cached.
        $value = $DB->get_field('config_plugins', 'value', ['plugin' => $component, 'name' => 'run_' . $marker]);
        $runs = is_string($value) ? json_decode($value, true) : [];

        return is_array($runs) ? array_values(array_map('intval', $runs)) : [];
    }
}
