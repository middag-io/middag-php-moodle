<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http {
    use Middag\Moodle\Tests\Http\Fixture\HeaderRecorder;

    if (!\function_exists(__NAMESPACE__ . '\header')) {
        function header(string $header, bool $replace = true, int $response_code = 0): void
        {
            if (HeaderRecorder::$active instanceof HeaderRecorder) {
                HeaderRecorder::$active->header($header, $replace);

                return;
            }

            \header($header, $replace, $response_code);
        }

        /**
         * @return list<string>
         */
        function headers_list(): array
        {
            return HeaderRecorder::$active instanceof HeaderRecorder ? HeaderRecorder::$active->lines : \headers_list();
        }

        function headers_sent(&$filename = null, &$line = null): bool
        {
            if (HeaderRecorder::$active instanceof HeaderRecorder) {
                if (HeaderRecorder::$active->sent === null) {
                    return false;
                }

                [$filename, $line] = HeaderRecorder::$active->sent;

                return true;
            }

            return \headers_sent($filename, $line);
        }

        function http_response_code(int $response_code = 0): bool|int
        {
            if (HeaderRecorder::$active instanceof HeaderRecorder) {
                HeaderRecorder::$active->status = $response_code;

                return true;
            }

            return \http_response_code($response_code);
        }
    }
}

namespace Middag\Framework\Http {
    if (!\function_exists(__NAMESPACE__ . '\register_shutdown_function')) {
        function register_shutdown_function(callable $callback, mixed ...$args): void
        {
            if (($GLOBALS['__middag_test_capture_shutdown'] ?? false) === true) {
                $GLOBALS['__middag_test_shutdown'][] = 'fatal-error-handler';

                return;
            }

            \register_shutdown_function($callback, ...$args);
        }
    }
}

namespace Middag\Framework\Kernel {
    if (!\function_exists(__NAMESPACE__ . '\register_shutdown_function')) {
        function register_shutdown_function(callable $callback, mixed ...$args): void
        {
            if (($GLOBALS['__middag_test_capture_shutdown'] ?? false) === true) {
                $GLOBALS['__middag_test_shutdown'][] = 'shutdown-cleanup';

                return;
            }

            \register_shutdown_function($callback, ...$args);
        }
    }
}

namespace {
    // is_https(): follows $GLOBALS['__middag_test_is_https'] when set, else the wwwroot scheme.
    if (!\function_exists('is_https')) {
        function is_https(): bool
        {
            global $CFG;

            if (isset($GLOBALS['__middag_test_is_https'])) {
                return (bool) $GLOBALS['__middag_test_is_https'];
            }

            return isset($CFG->wwwroot) && str_starts_with((string) $CFG->wwwroot, 'https://');
        }
    }

    // redirect(): Moodle's own prints a page and ends the request; the kernel never calls it.
    if (!\function_exists('redirect')) {
        function redirect(mixed $url, string $message = '', ?int $delay = null, string $messagetype = 'info'): never
        {
            $GLOBALS['__middag_test_redirect_called'] = true;

            throw new LogicException('Moodle redirect() was called.');
        }
    }

    // core_shutdown_manager: keeps the registered functions; a test runs them.
    if (!\class_exists('core_shutdown_manager', false)) {
        class core_shutdown_manager
        {
            /** @var list<callable> */
            public static array $functions = [];

            public static function register_function(callable $function, ?array $params = null): void
            {
                self::$functions[] = $function;
            }

            /** Run and forget the registered functions, as Moodle's shutdown handler does. */
            public static function run(): void
            {
                $functions = self::$functions;
                self::$functions = [];

                foreach ($functions as $function) {
                    $function();
                }
            }
        }
    }
}

namespace Slim\Routing {
    if (!\class_exists(RouteContext::class, false)) {
        /**
         * The route of the request Moodle's router is dispatching; a test sets
         * `$GLOBALS['__middag_test_dispatched_route']` to the callable of that route.
         */
        class RouteContext
        {
            public static function fromRequest(object $request): self
            {
                return new self();
            }

            public function getRoute(): ?object
            {
                $callable = $GLOBALS['__middag_test_dispatched_route'] ?? null;

                return $callable === null ? null : new readonly class($callable) {
                    public function __construct(private mixed $callable) {}

                    public function getCallable(): mixed
                    {
                        return $this->callable;
                    }
                };
            }
        }
    }
}

namespace core\router {
    if (!\class_exists(util::class, false)) {
        class util
        {
            public static function get_reflected_method_from_callable(array|callable|string $callable): ?\ReflectionMethod
            {
                return \is_array($callable) ? new \ReflectionMethod($callable[0], $callable[1]) : null;
            }
        }
    }
}
