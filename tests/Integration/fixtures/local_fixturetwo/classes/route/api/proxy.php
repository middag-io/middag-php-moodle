<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace local_fixturetwo\route\api;

use core\router\route;
use local_fixturetwo\app\Kernel;
use Middag\Moodle\Support\RouterBridgeSupport;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

// r.php loads no lib.php: the class registers the library's autoloader itself.
require_once __DIR__ . '/../../../lib.php';

/**
 * The fixture's native route on Moodle 5.1+: r.php/api/rest/v2/local_fixturetwo/...
 * reaches the product's kernel through the bridge. Moodle 4.5 never loads it.
 */
#[route(path: '')]
final class proxy
{
    #[route(path: '[/{path:.*}]', method: ['GET', 'POST'])]
    public function handle(ServerRequestInterface $request, ResponseInterface $response, string $path = ''): ResponseInterface
    {
        return RouterBridgeSupport::proxyRequest(Kernel::class, $request, $response, $path);
    }
}
