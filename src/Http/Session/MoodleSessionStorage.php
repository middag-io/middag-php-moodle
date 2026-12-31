<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Session;

use Middag\Framework\Http\Session\HostSessionInactiveException;
use Middag\Framework\Http\Session\HostSessionOwnedException;
use Middag\Framework\Http\Session\HostSessionStorage;
use SessionHandlerInterface;
use Symfony\Component\HttpFoundation\Session\SessionBagInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MetadataBag;
use Symfony\Component\HttpFoundation\Session\Storage\PhpBridgeSessionStorage;
use Symfony\Component\HttpFoundation\Session\Storage\Proxy\AbstractProxy;

/**
 * The session storage of one plugin over the session Moodle opened.
 *
 * Moodle's `\core\session\manager` owns the session id, the save handler, the
 * lock, the regeneration and the close. This storage is a guest in that
 * session:
 *
 * - it binds the plugin's bags to `$_SESSION` under the keys
 *   `_middag_<component>_attributes`, `_middag_<component>_flashes` and
 *   `_middag_<component>_meta`, next to Moodle's `SESSION` and `USER`;
 * - `start()` and `getBag()` throw {@see HostSessionInactiveException} when
 *   Moodle's session is not open, so a write after
 *   `\core\session\manager::write_close()` fails at the call site instead of
 *   being lost;
 * - `regenerate()`, `setId()` and `setName()` throw
 *   {@see HostSessionOwnedException}: only Moodle changes the session id;
 * - `save()` does nothing: Moodle writes and closes the session;
 * - it never installs a save handler, whatever the session state is.
 *
 * `MoodleBootstrap::configure()` binds one per plugin; a consumer does not
 * build it.
 *
 * @api
 */
final class MoodleSessionStorage extends PhpBridgeSessionStorage implements HostSessionStorage
{
    private readonly MoodleHostSessionState $host;

    /**
     * @param string                      $component the plugin's component, such as `local_example`
     * @param null|MoodleHostSessionState $host      what Moodle says about its session; @internal
     */
    public function __construct(string $component, ?MoodleHostSessionState $host = null)
    {
        $this->host = $host ?? new MoodleHostSessionState();

        parent::__construct(null, new MetadataBag(self::bagKey($component, 'meta')));
    }

    /**
     * The `$_SESSION` key of one bag of a plugin: `_middag_<component>_<bag>`.
     *
     * @param string $bag `attributes`, `flashes` or `meta`
     */
    public static function bagKey(string $component, string $bag): string
    {
        return '_middag_' . $component . '_' . $bag;
    }

    public function hostSessionActive(): bool
    {
        return $this->host->active();
    }

    public function supportsRegenerate(): bool
    {
        return false;
    }

    public function supportsSave(): bool
    {
        return false;
    }

    public function start(): bool
    {
        $this->assertActive();

        return parent::start();
    }

    public function getBag(string $name): SessionBagInterface
    {
        $this->assertActive();

        return parent::getBag($name);
    }

    public function getId(): string
    {
        return $this->host->id();
    }

    public function setId(string $id): void
    {
        throw new HostSessionOwnedException('Moodle owns the session id; it cannot be set from here.');
    }

    public function setName(string $name): void
    {
        throw new HostSessionOwnedException('Moodle owns the session name; it cannot be set from here.');
    }

    public function regenerate(bool $destroy = false, ?int $lifetime = null): bool
    {
        throw new HostSessionOwnedException('Moodle owns the session id; regenerate it through \core\session\manager.');
    }

    /**
     * Nothing to write: the bags live in `$_SESSION`, which Moodle writes when
     * it closes the session.
     */
    public function save(): void {}

    /**
     * Never reaches `session_set_save_handler()`: the handler is Moodle's. The
     * proxy only answers the questions the base class asks (`session_status()`,
     * `session_id()`, `session_name()`).
     */
    public function setSaveHandler(AbstractProxy|SessionHandlerInterface|null $saveHandler): void
    {
        $this->saveHandler = new class extends AbstractProxy {};
    }

    private function assertActive(): void
    {
        if (!$this->hostSessionActive()) {
            throw new HostSessionInactiveException('The Moodle session is not open (closed by \core\session\manager::write_close(), or an entry without a session): nothing can be read from or written to it.');
        }
    }
}
