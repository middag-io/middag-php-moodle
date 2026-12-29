<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

return [
    'the configuration of the product does not reach the log' => [
        'by' => ['l08', 'l09', 'l28'],
        ['src/Logging/MoodleLogger.php', '$this->redactor = $redactor ?? new DefaultSecretRedactor();', '$this->redactor = new DefaultSecretRedactor();'],
    ],
    'the fields are not looked at before the line' => [
        'by' => ['l05', 'l07', 'l23'],
        ['src/Logging/MoodleLogger.php', '(new RedactingLogger(new LineWriter($this->redactor, $this->trace), $this->redactor))->log(', '(new LineWriter($this->redactor, $this->trace))->log('],
    ],
    'the request is not in the line' => [
        'by' => ['l01', 'l02', 'l29'],
        ['src/Logging/DebuggingWriter.php', 'if (is_array($trace)) {', "if (is_array(\$trace)) {\n            \$trace['requestId'] = null;"],
    ],
    'the fields are not in the line' => [
        'by' => ['l01', 'l17'],
        ['src/Logging/LineWriter.php', "\$interpolated .= ' [' . implode(', ', \$pairs) . ']';", ''],
    ],
    'a broken log of the plugin stops who writes' => [
        'by' => ['l24', 'aLogGivenToTheReadyContainerIsReadAndStopsNobodyWhenItBreaks'],
        ['src/Runtime/Container/FailSafeLoggerReferencesPass.php', 'if ($value instanceof Reference && (string) $value === LoggerInterface::class) {', 'if (false) {'],
    ],
    'a plugin that gives its log to the ready container does not start' => [
        'by' => ['aLogGivenToTheReadyContainerIsReadAndStopsNobodyWhenItBreaks'],
        ['src/Runtime/Container/FailSafeLoggerPass.php', 'if ($container->hasAlias(LoggerInterface::class) || self::isDecorated($container)) {', 'if (true) {'],
    ],
    'the log that a script asks for is not protected' => [
        'by' => ['aLogGivenToTheReadyContainerIsReadAndStopsNobodyWhenItBreaks'],
        ['src/Runtime/Kernel.php', '$id === LoggerInterface::class && $container->has(FailSafeLoggerPass::ID) ? FailSafeLoggerPass::ID : $id', '$id'],
    ],
    'a field takes a name of the trace' => [
        'by' => ['l29'],
        ['src/Logging/LineWriter.php', 'if ($this->trace instanceof LogTrace) {', 'if (false) {'],
    ],
    'the environment of the plugin is not in the trace' => [
        'by' => ['l29'],
        ['src/Runtime/MoodleBootstrap.php', "\$builder->setParameter(LogTrace::ENVIRONMENT_PARAMETER, \$builder->getParameter('kernel.environment'));", ''],
    ],
];
