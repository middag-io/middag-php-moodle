<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime\Container;

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\DeliveryPolicies;
use Middag\Framework\Bus\DependencyInjection\DurableFailureTransports;
use Middag\Framework\Bus\DependencyInjection\MessengerConfigurator;
use Middag\Framework\Bus\DependencyInjection\MessengerConsoleCommands;
use Middag\Framework\Bus\DependencyInjection\MessengerTopology;
use Middag\Framework\Bus\Transport\DurableFailureTransportFactoryInterface;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\Contract\HostLoginPolicyInterface;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Contract\BootFailurePolicyInterface;
use Middag\Framework\Observability\ErrorReports;
use Middag\Moodle\Bus\MoodleAdhocTransportFactory;
use Middag\Moodle\Bus\MoodleFailureTransportFactory;
use Middag\Moodle\Bus\MoodleUserContextMiddleware;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Logging\MinimumLevelLogger;
use Psr\Log\LogLevel;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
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
 * - it fails the compile when an adhoc transport has no durable failure
 *   transport, or a `moodle-failed://` transport has no failure table;
 * - it wires the three `messenger:failed:*` commands to the failure transport
 *   and tags them as host entries;
 * - it inserts the middleware that sets up a received message's Moodle user
 *   into the middleware list of every bus, between the failed-message
 *   processing and the sending, before `MessengerPass` reads the list;
 * - it wraps the logger of Symfony's send and handle middleware and of the
 *   worker factory in a filter that drops what is below WARNING, so a routine
 *   dispatch, a handled message and a worker stop, all logged at INFO, never
 *   reach `MoodleLogger` and its `debugging()` call. The retry and
 *   failure-transport listeners stay outside the filter and reach the
 *   container logger as they log: a retry at warning, a message removed after
 *   its last retry at critical, and a move to the failure transport at info.
 *
 * @internal registered by MoodleBootstrap::configure()
 */
final class MoodleHostEntryPass implements CompilerPassInterface
{
    public const int PRIORITY = 50;

    /** The abstract middleware definitions whose bus copies log every dispatch at INFO. */
    private const array LOGGING_MIDDLEWARE = ['messenger.middleware.send_message', 'messenger.middleware.handle_message'];

    /** The worker factory, whose worker logs every handled message and its stop at INFO. */
    private const string WORKER_FACTORY = 'middag.worker_factory';

    /** The position of the logger among the worker factory's arguments. */
    private const int WORKER_FACTORY_LOGGER = 4;

    private const string FAILED_MESSAGE_PROCESSING = 'failed_message_processing_middleware';

    private const string SEND_MESSAGE = 'send_message';

    public function process(ContainerBuilder $container): void
    {
        // The access gate, its reader and the login policy: Kernel::decideForAction()
        // reads them for a callback outside the kernel. The error reports: its boot does.
        foreach ([CommandSerializer::class, DeliveryPolicies::class, HttpKernelFactory::ACCESS_GATE_ID, HttpKernelFactory::ACCESS_READER_ID, HostLoginPolicyInterface::class, ErrorReports::class] as $id) {
            $this->tag($container, $id);
        }

        // Kernel::bootModules() reads the plugin's choice. An alias carries no tag.
        $policy = BootFailurePolicyInterface::class;
        if ($container->hasAlias($policy) && $container->has($policy)) {
            $container->setDefinition($policy, clone $container->findDefinition($policy));
        }

        $this->tag($container, $policy);

        // It stops the compile at once: the framework's own pass over the queues
        // would stop it next, with a message that names no table of Moodle.
        $this->checkFailureTransports($container);
        $this->wireFailedMessageCommands($container);
        $this->insertUserContextMiddleware($container);
        $this->thresholdMessengerLoggers($container);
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
     * Each transport with the DSN `moodle-adhoc://` needs a durable failure
     * transport: the consumer's table behind `moodle-failed://default`, or
     * another one whose factory implements the framework's
     * {@see DurableFailureTransportFactoryInterface}. A `moodle-failed://`
     * transport needs the table name passed to `MoodleBootstrap`.
     */
    private function checkFailureTransports(ContainerBuilder $container): void
    {
        $declarations = [];

        foreach (MessengerTopology::fromContainer($container) as $declaration) {
            $declarations[$declaration->name] = $declaration;
        }

        $table = $container->hasParameter('middag.moodle.failure_table') ? $container->getParameter('middag.moodle.failure_table') : null;
        $table = is_string($table) && $table !== '' ? $table : null;

        $adhoc = [];
        $problems = [];

        foreach ($declarations as $name => $declaration) {
            if ($table === null && str_starts_with($declaration->dsn, MoodleFailureTransportFactory::SCHEME)) {
                throw new MoodleConfigurationException(sprintf(
                    'The transport "%s" uses the DSN %s%s, and no failure table name was passed to MoodleBootstrap. Pass the name of the table the plugin creates in its db/install.xml, or declare another durable failure transport.',
                    $name,
                    MoodleFailureTransportFactory::SCHEME,
                    MoodleFailureTransportFactory::HOST,
                ));
            }

            if (!str_starts_with($declaration->dsn, MoodleAdhocTransportFactory::SCHEME)) {
                continue;
            }

            $adhoc[] = $name;
            $failure = $declaration->failureTransport;

            // The framework's configurator refuses a failure transport that is
            // not declared, so a missing one reads as an empty, unreadable DSN.
            $failureDsn = $failure === null ? '' : ($declarations[$failure]->dsn ?? '');

            if ($failure === null) {
                $problems[] = sprintf('"%s" has no failure transport', $name);
            } elseif (!DurableFailureTransports::isDurable($container, $failureDsn)) {
                $problems[] = sprintf('the failure transport "%s" of "%s" is %s, which is not durable', $failure, $name, $this->scheme($failureDsn));
            }
        }

        if ($problems === []) {
            return;
        }

        $example = $table ?? 'local_example_failed';

        throw new MoodleConfigurationException(sprintf(
            "The plugin declares the adhoc transports [%s] and has no durable place to keep failed messages: %s. Either create the failure table in the plugin's db/install.xml, pass its name to the MoodleBootstrap constructor and declare a transport with the DSN %s%s as the failure transport, or declare a failure transport whose factory implements %s (durable schemes here: %s). The table definition to copy, with %s as the table name:\n%s",
            implode(', ', $adhoc),
            implode('; ', $problems),
            MoodleFailureTransportFactory::SCHEME,
            MoodleFailureTransportFactory::HOST,
            DurableFailureTransportFactoryInterface::class,
            implode(', ', DurableFailureTransports::schemes($container)) ?: 'none',
            $example,
            $this->xmldbSnippet($example),
        ));
    }

    /**
     * The scheme of a DSN, for a message; never the rest, which may hold a credential.
     */
    private function scheme(string $dsn): string
    {
        return preg_match('#^[a-z][a-z0-9+.-]*://#', $dsn, $match) === 1 ? $match[0] : 'a DSN whose scheme cannot be read';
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
     * Wrap the logger the two middleware definitions and the worker factory
     * receive in a filter that forwards only WARNING and above. Each bus's
     * middleware is a child of these definitions, so it inherits the call. A
     * definition without a logger is left as it is.
     */
    private function thresholdMessengerLoggers(ContainerBuilder $container): void
    {
        foreach (self::LOGGING_MIDDLEWARE as $id) {
            if (!$container->hasDefinition($id)) {
                continue;
            }

            $definition = $container->getDefinition($id);
            $calls = $definition->getMethodCalls();

            foreach ($calls as $index => $call) {
                if ($call[0] === 'setLogger' && isset($call[1][0])) {
                    $calls[$index][1][0] = $this->threshold($call[1][0]);
                }
            }

            $definition->setMethodCalls($calls);
        }

        if ($container->hasDefinition(self::WORKER_FACTORY)) {
            $factory = $container->getDefinition(self::WORKER_FACTORY);
            $arguments = $factory->getArguments();

            if (isset($arguments[self::WORKER_FACTORY_LOGGER])) {
                $factory->replaceArgument(self::WORKER_FACTORY_LOGGER, $this->threshold($arguments[self::WORKER_FACTORY_LOGGER]));
            }
        }
    }

    /**
     * The given logger argument, wrapped once in the WARNING filter.
     */
    private function threshold(mixed $logger): mixed
    {
        if ($logger instanceof Definition && $logger->getClass() === MinimumLevelLogger::class) {
            return $logger;
        }

        return (new Definition(MinimumLevelLogger::class))->setArguments([$logger, LogLevel::WARNING]);
    }
}
