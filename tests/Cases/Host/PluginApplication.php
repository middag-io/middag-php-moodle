<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

use core_shutdown_manager;
use Middag\Framework\Tests\Cases\RunningApplication;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Runtime\Kernel;
use Psr\Container\ContainerInterface;
use ReflectionProperty;
use Symfony\Component\Console\Application;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The application of a set inside the plugin, in this process.
 *
 * The library keeps one kernel for each class, for as long as the process
 * lives. So each application here has a kernel class of its own.
 */
final class PluginApplication implements RunningApplication
{
    /** @var class-string<CaseKernel> */
    public readonly string $kernel;

    private static int $count = 0;

    /** @param array<string, mixed> $options */
    public function __construct(string $projectDir, array $options)
    {
        $name = 'Kernel' . ++self::$count;
        eval("namespace Middag\\Moodle\\Tests\\Cases\\Host\\Started; final class {$name} extends \\Middag\\Moodle\\Tests\\Cases\\Host\\CaseKernel { public static array \$started; protected static function started(): array { return self::\$started; } }");
        $this->kernel = "Middag\\Moodle\\Tests\\Cases\\Host\\Started\\{$name}";
        $this->kernel::$started = [$projectDir, $options];
        CaseKernel::use($this->kernel);
        self::mailBy($options['mailerDsn'] ?? 'null://null');

        try {
            $this->kernel::init();
        } catch (KernelBootException $exception) {
            // The reason of the start that failed, which the library keeps as the cause.
            throw $exception->getPrevious() ?? $exception;
        }
    }

    public function container(): ContainerInterface
    {
        return $this->kernel::container();
    }

    /** Moodle has no console of the plugin: each command has its file. This only reaches the ones of the set. */
    public function console(): Application
    {
        $console = new Application();
        $console->addCommand(new AdhocCommand());
        $container = $this->container();

        if ($container instanceof ContainerBuilder) {
            foreach ($container->findTaggedServiceIds('cases.command') as $id => $tags) {
                $console->addCommand($container->get($id));
            }
        }

        return $console;
    }

    /** As the page of the plugin does. The process of a page has one plugin that answers, and here each application is one. */
    public function handle(Request $request): Response
    {
        CaseKernel::asks($request);
        // What Moodle and the library say once for each page: which plugin the address is of, and that it began.
        (new ReflectionProperty(Kernel::class, 'servingPlugin'))->setValue(null, $this->kernel);
        (new ReflectionProperty(Kernel::class, 'entryTaken'))->setValue((new ReflectionProperty(Kernel::class, 'instances'))->getValue()[$this->kernel], false);

        return $this->kernel::handleReturning();
    }

    /** The library asks Moodle to do it at the end of the process, which here is the one of every test. */
    public function terminate(Request $request, Response $response): void
    {
        $callbacks = new ReflectionProperty(core_shutdown_manager::class, 'callbacks');
        $asked = $callbacks->getValue();
        [$callback] = array_pop($asked);
        $callbacks->setValue(null, $asked);
        $callback();
    }

    /** The server of the mail is a setting of the site, and so is to have none. */
    private static function mailBy(string $dsn): void
    {
        global $CFG;

        $server = parse_url($dsn);
        $CFG->noemailever = ($server['scheme'] ?? null) !== 'smtp';
        $CFG->smtphosts = $CFG->noemailever ? '' : "{$server['host']}:{$server['port']}";
        // It would keep the connection of the case before.
        get_mailer('close');
    }
}
