<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime\Container;

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\DependencyInjection\MessengerConfigurator;
use Middag\Framework\Bus\DependencyInjection\MessengerConsoleCommands;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\Contract\HostLoginPolicyInterface;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Moodle\Bus\MoodleAdhocTransportFactory;
use Middag\Moodle\Bus\MoodleFailureTransportFactory;
use Middag\Moodle\Bus\MoodleUserContextMiddleware;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The tagging pass of the Moodle bootstrap.
 *
 * It runs at priority 50, before the module passes (0) and after Symfony's
 * autoconfiguration, and it does five things:
 *
 * - it tags the ids that Moodle code outside the container reads by class, so
 *   `CommandSerializer::class` is a host entry under its own id and the
 *   messenger task bases never read it through an alias; the framework's
 *   `HostVisibilityPass` stays the one place that makes a service public;
 * - it fails the compile when an adhoc transport is declared and the failure
 *   table or the failure transport is missing;
 * - it wires the three `messenger:failed:*` commands to the failure transport
 *   and tags them as host entries;
 * - it inserts the middleware that sets up a received message's Moodle user
 *   into the middleware list of every bus, between the failed-message
 *   processing and the sending, before `MessengerPass` reads the list;
 * - it gives Symfony's send and handle middleware the logger that drops what
 *   is below WARNING, so a routine dispatch logged at INFO never reaches
 *   `MoodleLogger` and its `debugging()` call. Retries and moves to the
 *   failure transport log through their own listeners, at warning and error.
 *
 * @internal registered by MoodleBootstrap::configure()
 */
final class MoodleHostEntryPass implements CompilerPassInterface
{
    public const int PRIORITY = 50;

    /** The logger of Symfony's send and handle middleware: WARNING and above. */
    public const string MESSENGER_MIDDLEWARE_LOGGER_ID = 'middag.moodle.messenger_middleware_logger';

    /** The abstract middleware definitions whose bus copies log every dispatch at INFO. */
    private const array LOGGING_MIDDLEWARE = ['messenger.middleware.send_message', 'messenger.middleware.handle_message'];

    private const string FAILED_MESSAGE_PROCESSING = 'failed_message_processing_middleware';

    private const string SEND_MESSAGE = 'send_message';

    public function process(ContainerBuilder $container): void
    {
        // The access gate, its reader and the login policy: Kernel::decideForAction()
        // reads them for a callback outside the kernel.
        foreach ([CommandSerializer::class, HttpKernelFactory::ACCESS_GATE_ID, HttpKernelFactory::ACCESS_READER_ID, HostLoginPolicyInterface::class] as $id) {
            $this->tag($container, $id);
        }

        $this->checkFailureTable($container);
        $this->wireFailedMessageCommands($container);
        $this->insertUserContextMiddleware($container);
        $this->thresholdMiddlewareLogger($container);
    }

    private function tag(ContainerBuilder $container, string $id): void
    {
        if (!$container->hasDefinition($id)) {
            return;
        }

        $definition = $container->getDefinition($id);

        if (!$definition->hasTag(HostVisibilityPass::HOST_ENTRY_TAG)) {
            $definition->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        }
    }

    /**
     * A transport with the DSN `moodle-adhoc://` needs the consumer's failure table and a `moodle-failed://` transport.
     */
    private function checkFailureTable(ContainerBuilder $container): void
    {
        $adhoc = [];
        $failed = [];

        foreach ($container->findTaggedServiceIds('messenger.receiver') as $id => $tags) {
            $dsn = $container->getDefinition($id)->getArguments()[0] ?? null;

            if (!is_string($dsn)) {
                continue;
            }

            $name = (string) ($tags[0]['alias'] ?? $id);

            if (str_starts_with($dsn, MoodleAdhocTransportFactory::SCHEME)) {
                $adhoc[] = $name;
            } elseif (str_starts_with($dsn, MoodleFailureTransportFactory::SCHEME)) {
                $failed[] = $name;
            }
        }

        if ($adhoc === []) {
            return;
        }

        $table = $container->hasParameter('middag.moodle.failure_table') ? (string) $container->getParameter('middag.moodle.failure_table') : '';

        if ($table !== '' && $failed !== []) {
            return;
        }

        throw new MoodleConfigurationException(sprintf(
            "The plugin declares the adhoc transports [%s] and has no place to keep failed messages: %s. Create the failure table in the plugin's db/install.xml, pass its name to the MoodleBootstrap constructor, and declare a transport with the DSN moodle-failed://default as the failure transport. The definition to copy, with %s as the table name:\n%s",
            implode(', ', $adhoc),
            $table === '' ? 'no failure table name was passed to MoodleBootstrap' : 'no transport with the DSN moodle-failed://default is declared',
            $table === '' ? 'local_example_failed' : $table,
            $this->xmldbSnippet($table === '' ? 'local_example_failed' : $table),
        ));
    }

    private function xmldbSnippet(string $table): string
    {
        return <<<XML
            <TABLE NAME="{$table}" COMMENT="Messages the Messenger worker could not deliver">
              <FIELDS>
                <FIELD NAME="id" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="true"/>
                <FIELD NAME="body" TYPE="text" NOTNULL="true" SEQUENCE="false"/>
                <FIELD NAME="headers" TYPE="text" NOTNULL="true" SEQUENCE="false"/>
                <FIELD NAME="transport" TYPE="char" LENGTH="100" NOTNULL="true" SEQUENCE="false"/>
                <FIELD NAME="timecreated" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
                <FIELD NAME="availableat" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
              </FIELDS>
              <KEYS>
                <KEY NAME="primary" TYPE="primary" FIELDS="id"/>
              </KEYS>
              <INDEXES>
                <INDEX NAME="timecreated" UNIQUE="false" FIELDS="timecreated"/>
                <INDEX NAME="availableat" UNIQUE="false" FIELDS="availableat"/>
              </INDEXES>
            </TABLE>
            XML;
    }

    /**
     * Complete the three failed-message commands over the failure transport and make them host entries.
     */
    private function wireFailedMessageCommands(ContainerBuilder $container): void
    {
        $name = $container->hasParameter(MessengerConfigurator::FAILURE_PARAMETER) ? $container->getParameter(MessengerConfigurator::FAILURE_PARAMETER) : null;

        if (!is_string($name) || !$container->hasDefinition('messenger.transport.' . $name)) {
            return;
        }

        $locator = ServiceLocatorTagPass::register($container, [$name => new Reference('messenger.transport.' . $name)]);

        foreach ([MessengerConsoleCommands::FAILED_SHOW, MessengerConsoleCommands::FAILED_RETRY, MessengerConsoleCommands::FAILED_REMOVE] as $id) {
            if (!$container->hasDefinition($id)) {
                continue;
            }

            $container->getDefinition($id)
                ->replaceArgument(0, $name)
                ->replaceArgument(1, $locator);
            $this->tag($container, $id);
        }
    }

    private function insertUserContextMiddleware(ContainerBuilder $container): void
    {
        foreach (array_keys($container->findTaggedServiceIds('messenger.bus')) as $bus) {
            $parameter = $bus . '.middleware';

            if (!$container->hasParameter($parameter)) {
                continue;
            }

            /** @var list<array{id: string, arguments?: array<mixed>}> $middleware */
            $middleware = $container->getParameter($parameter);
            $ids = array_column($middleware, 'id');

            if (in_array(MoodleUserContextMiddleware::ID, $ids, true)) {
                continue;
            }

            $position = array_search(self::SEND_MESSAGE, $ids, true);

            if ($position === false) {
                $after = array_search(self::FAILED_MESSAGE_PROCESSING, $ids, true);
                $position = $after === false ? count($ids) : $after + 1;
            }

            array_splice($middleware, (int) $position, 0, [['id' => MoodleUserContextMiddleware::ID]]);
            $container->setParameter($parameter, $middleware);
        }
    }

    /**
     * Point the `setLogger()` call of the two middleware definitions at the
     * logger that drops what is below WARNING. Each bus's middleware is a child
     * of these definitions, so it inherits the call.
     */
    private function thresholdMiddlewareLogger(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::MESSENGER_MIDDLEWARE_LOGGER_ID)) {
            return;
        }

        $logger = new Reference(self::MESSENGER_MIDDLEWARE_LOGGER_ID, ContainerBuilder::IGNORE_ON_INVALID_REFERENCE);

        foreach (self::LOGGING_MIDDLEWARE as $id) {
            if (!$container->hasDefinition($id)) {
                continue;
            }

            $definition = $container->getDefinition($id);
            $calls = $definition->getMethodCalls();

            foreach ($calls as $index => $call) {
                if ($call[0] === 'setLogger') {
                    $calls[$index][1] = [$logger];
                }
            }

            $definition->setMethodCalls($calls);
        }
    }
}
