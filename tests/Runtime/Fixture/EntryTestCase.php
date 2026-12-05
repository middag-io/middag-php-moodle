<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use ArrayObject;
use core_shutdown_manager;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Http\Fixture\HeaderRecorder;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The setup of the entry tests: a fixture product that serves the routes of
 * {@see EntryController}, a Moodle tree on disk whose `local_producta` plugin
 * owns the running script, a header recorder in place of PHP's header
 * functions, and the Moodle shutdown manager and the framework's shutdown
 * registration captured so nothing outlives the test.
 *
 * @internal
 */
abstract class EntryTestCase extends KernelTestCase
{
    protected ServingScript $script;

    protected HeaderRecorder $headers;

    /** @var array<string, mixed> */
    private array $savedServer = [];

    /** @var array<string, mixed> */
    private array $savedGlobals = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->savedServer = $_SERVER;
        $this->savedGlobals = ['get' => $_GET, 'post' => $_POST, 'files' => $_FILES, 'cookie' => $_COOKIE];
        $this->script = new ServingScript();
        $this->headers = HeaderRecorder::start();
        core_shutdown_manager::$functions = [];
        $GLOBALS['__middag_test_capture_shutdown'] = true;
        $GLOBALS['__middag_test_shutdown'] = [];
        unset($GLOBALS['__middag_test_is_https'], $GLOBALS['__middag_test_dispatched_route']);
        RecordingLogger::$records = [];
        EntryController::$seen = [];
        EntryController::$inside = null;

        EntryComposition::install(ProductAKernel::class, 'local_producta');
    }

    protected function tearDown(): void
    {
        HeaderRecorder::stop();
        $this->script->remove();
        core_shutdown_manager::$functions = [];
        unset($GLOBALS['__middag_test_capture_shutdown'], $GLOBALS['__middag_test_shutdown'], $GLOBALS['__middag_test_is_https'], $GLOBALS['__middag_test_dispatched_route']);
        $_SERVER = $this->savedServer;
        [$_GET, $_POST, $_FILES, $_COOKIE] = [$this->savedGlobals['get'], $this->savedGlobals['post'], $this->savedGlobals['files'], $this->savedGlobals['cookie']];

        global $CFG;
        unset($CFG->sslproxy, $CFG->dirroot, $CFG->debugdisplay);

        parent::tearDown();
    }

    /**
     * Make `local_producta` own the running script and give the globals the
     * shape of a request for `$path` under its entry script.
     */
    protected function runAsProductA(string $path = '/hello', string $method = 'GET'): void
    {
        $directory = $this->script->plugin('producta');
        $this->script->run($directory . '/index.php');
        $this->globalsFor('/local/producta/index.php', $path, $method);
    }

    protected function globalsFor(string $entry, string $path, string $method = 'GET'): void
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = $entry . $path;
        $_SERVER['SCRIPT_NAME'] = $entry;
        $_SERVER['PHP_SELF'] = $entry . $path;
        $_SERVER['QUERY_STRING'] = '';
        $_SERVER['HTTP_HOST'] = 'forged.example';
        $_SERVER['SERVER_NAME'] = 'forged.example';
        $_SERVER['SERVER_PORT'] = '80';
        $_GET = [];
        $_POST = [];
    }

    /**
     * Record, for each handled request, whether it ran as the main request.
     *
     * @param class-string<Kernel> $kernel
     *
     * @return ArrayObject<int, array{path: string, main: bool}>
     */
    protected function recordRequestTypes(string $kernel): ArrayObject
    {
        $types = new ArrayObject();
        $dispatcher = $kernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::REQUEST, static function (RequestEvent $event) use ($types): void {
            $types->append(['path' => $event->getRequest()->getPathInfo(), 'main' => $event->isMainRequest()]);
        }, 1000);

        return $types;
    }

    protected function get(string $path): Request
    {
        return Request::create($path);
    }
}
