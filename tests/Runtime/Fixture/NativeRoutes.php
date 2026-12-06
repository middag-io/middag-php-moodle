<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// The route classes live outside the PSR-4 tree: their namespaces are Moodle
// component namespaces, which `composer dump-autoload --strict-psr` refuses.
require_once __DIR__ . '/../../fixtures/native-routes/ProxyRoutes.php';
