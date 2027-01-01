<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

return [
    'the modules do not boot' => [
        ['src/Runtime/Kernel.php', '$runner->bootModules($runner->registerModules($modules, $container));', ''],
    ],
    'the plugin does not say what a module that fails does' => [
        ['src/Runtime/Kernel.php', '$policy = $container->has(BootFailurePolicyInterface::class) ? $container->get(BootFailurePolicyInterface::class) : null;', '$policy = null;'],
    ],
];
