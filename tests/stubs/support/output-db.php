<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

/*
 * Moodle function/class stubs for the output / html / db / cache / lock Support
 * wrappers. Guarded with !function_exists / !class_exists so the file is
 * order-independent and purely additive (mirrors tests/stubs/support/request.php
 * and config-env.php). Dynamic returns are driven via $GLOBALS['__middag_test_*']
 * so tests stay in control; stubs throw when the matching throw flag is set,
 * letting tests reach the wrappers' catch branches.
 *
 * $OUTPUT and $DB are injected directly as recording doubles by the OutputSupport
 * and DbSupport tests, so no central function/class stub is needed for those two.
 */

// --- HtmlWriterSupport ---
// html_to_text() is the only free function HtmlWriterSupport wraps. The
// core\output\html_writer static helpers it delegates to live on a central
// bootstrap stub that currently exposes only random_id/attributes/link (see the
// batch report's centralStubNeeds). html_table is added here so the (skipped)
// table() test can construct a fixture once the central html_writer::table()
// method lands.

if (!function_exists('html_to_text')) {
    function html_to_text($html, $width = 75, $dolinks = true, $options = null): string
    {
        return $GLOBALS['__middag_test_html_to_text'] ?? ('text:' . $html);
    }
}

if (!class_exists('core_table\output\html_table', false)) {
    eval('namespace core_table\output; class html_table { public array $head = []; public array $data = []; public string $id = ""; }');
}

// --- CacheSupport ---
// core_cache\cache::make() returns a recording cache loader. make() throws when
// __middag_test_cache_make_throws is set (covers CacheSupport::make()'s catch and,
// downstream, every "make() returned null" guard). Each loader operation throws
// when its own flag is set (covers the per-method catch branches) and otherwise
// reads/writes the __middag_test_cache_store backing array. __middag_test_cache_simple_keys makes
// get/set/delete validate keys like a simpleKeys area. What is in __middag_test_cache_refuses
// (delete, set, purge) changes nothing, with the answer that Moodle gives.

if (!class_exists('core_cache\cache', false)) {
    eval(<<<'PHP'
        namespace core_cache;

        class cache
        {
            public static function make($component, $area)
            {
                if (!empty($GLOBALS['__middag_test_cache_make_throws'])) {
                    throw $GLOBALS['__middag_test_cache_make_throws'] instanceof \Throwable ? $GLOBALS['__middag_test_cache_make_throws'] : new \Exception('cache make failed');
                }

                return empty($GLOBALS['__middag_test_cache_off']) ? new self() : new disabled_cache();
            }

            public static function make_from_params($mode, $component, $area, array $identifiers = [], array $options = [])
            {
                $GLOBALS['__middag_test_cache_params'] = [$mode, $component, $area];

                return self::make($component, $area);
            }

            // With __middag_test_cache_simple_keys set, get/set/delete refuse a key
            // outside [a-zA-Z0-9_], as a Moodle area with simpleKeys does.
            private static function assertSimpleKey($key): void
            {
                if (!empty($GLOBALS['__middag_test_cache_down'])) {
                    throw new \Exception('the cache is down');
                }

                if (!empty($GLOBALS['__middag_test_cache_simple_keys']) && 1 !== \preg_match('/^[a-zA-Z0-9_]+$/', (string) $key)) {
                    throw new \InvalidArgumentException('Invalid simpleKeys key: ' . $key);
                }
            }

            public function get($key)
            {
                self::assertSimpleKey($key);
                if (!empty($GLOBALS['__middag_test_cache_get_throws'])) {
                    throw new \Exception('cache get failed');
                }
                $store = $GLOBALS['__middag_test_cache_store'] ?? [];

                return \array_key_exists($key, $store) ? $store[$key] : false;
            }

            public function set($key, $value)
            {
                self::assertSimpleKey($key);
                if (!empty($GLOBALS['__middag_test_cache_set_throws'])) {
                    throw new \Exception('cache set failed');
                }
                if (\in_array('set', $GLOBALS['__middag_test_cache_refuses'] ?? [], true)) {
                    return false;
                }
                $GLOBALS['__middag_test_cache_store'][$key] = $value;

                return $GLOBALS['__middag_test_cache_set_result'] ?? true;
            }

            public function has($key)
            {
                if (!empty($GLOBALS['__middag_test_cache_has_throws'])) {
                    throw new \Exception('cache has failed');
                }

                return \array_key_exists($key, $GLOBALS['__middag_test_cache_store'] ?? []);
            }

            public function delete($key)
            {
                self::assertSimpleKey($key);
                if (!empty($GLOBALS['__middag_test_cache_delete_throws'])) {
                    // A number is how many times it throws.
                    if (\is_int($GLOBALS['__middag_test_cache_delete_throws'])) {
                        --$GLOBALS['__middag_test_cache_delete_throws'];
                    }
                    throw new \Exception('cache delete failed');
                }
                if (!\array_key_exists($key, $GLOBALS['__middag_test_cache_store'] ?? []) || \in_array('delete', $GLOBALS['__middag_test_cache_refuses'] ?? [], true)) {
                    return $GLOBALS['__middag_test_cache_delete_result'] ?? false;
                }
                unset($GLOBALS['__middag_test_cache_store'][$key]);

                return $GLOBALS['__middag_test_cache_delete_result'] ?? true;
            }

            public function delete_many(array $keys)
            {
                if (!empty($GLOBALS['__middag_test_cache_delete_many_throws'])) {
                    throw new \Exception('cache delete_many failed');
                }
                foreach ($keys as $key) {
                    unset($GLOBALS['__middag_test_cache_store'][$key]);
                }

                // Real contract: the count actually processed (may be < count($keys)).
                return $GLOBALS['__middag_test_cache_delete_many_result'] ?? \count($keys);
            }

            public function get_many(array $keys)
            {
                if (!empty($GLOBALS['__middag_test_cache_get_many_throws'])) {
                    throw new \Exception('cache get_many failed');
                }

                return $GLOBALS['__middag_test_cache_get_many'] ?? [];
            }

            public function set_many(array $keyvalues)
            {
                if (!empty($GLOBALS['__middag_test_cache_set_many_throws'])) {
                    throw new \Exception('cache set_many failed');
                }
                foreach ($keyvalues as $key => $value) {
                    $GLOBALS['__middag_test_cache_store'][$key] = $value;
                }

                // Real contract: the count actually stored (may be < count($keyvalues)).
                return $GLOBALS['__middag_test_cache_set_many_result'] ?? \count($keyvalues);
            }

            public function purge()
            {
                if (!empty($GLOBALS['__middag_test_cache_purge_throws'])) {
                    throw new \Exception('cache purge failed');
                }
                if (!\in_array('purge', $GLOBALS['__middag_test_cache_refuses'] ?? [], true)) {
                    $GLOBALS['__middag_test_cache_store'] = [];
                }

                return true;
            }
        }
        PHP);
}

// core_cache\config says whether the site declares an area: only when
// $GLOBALS['__middag_test_cache_declared'] is true.
if (!class_exists('core_cache\config', false)) {
    eval('namespace core_cache; class config { public static function instance(): self { return new self(); } public function get_definition_by_id($id) { return ($GLOBALS["__middag_test_cache_declared"] ?? false) ? ["component" => $id] : false; } }');
}

// core_cache\factory says which stores the site has for an area and which ones it opened:
// $GLOBALS['__middag_test_cache_stores'] is ['configured' => [name => class], 'opened' => [name], 'off' => bool].
if (!class_exists('core_cache\factory', false)) {
    eval(<<<'PHP'
        namespace core_cache;

        class factory
        {
            public static function instance(): self { return empty($GLOBALS['__middag_test_cache_stores']['another']) ? new self() : new class extends factory {}; }
            public function is_initialising(): bool { return $GLOBALS['__middag_test_cache_stores']['initialising'] ?? false; }
            public function stores_disabled(): bool { return $GLOBALS['__middag_test_cache_stores']['off'] ?? false; }
            public function create_definition($component, $area) { return new class { public function get_mode() { return 1; } }; }
            public function create_config_instance() { return $this; }
            public function get_stores_for_definition($definition): array { return \array_map(static fn (string $class): array => ['class' => $class], $GLOBALS['__middag_test_cache_stores']['configured'] ?? []); }
            public function get_store_instances_in_use($definition): array
            {
                return \array_map(static fn (string $name): object => new class($name) { public function __construct(private string $name) {} public function my_name(): string { return $this->name; } }, $GLOBALS['__middag_test_cache_stores']['opened'] ?? []);
            }
        }

        class disabled_cache extends cache
        {
            public function set($key, $value) { return false; }
            public function get($key) { return false; }
            public function delete($key) { return false; }
        }
        PHP);
}

if (!class_exists('core_cache\store', false)) {
    eval('namespace core_cache; class store { public const MODE_APPLICATION = 1; public const MODE_SESSION = 2; public const MODE_REQUEST = 4; }');
}

// --- LockSupport ---
// core\lock\lock_config::get_lock_factory() returns a factory whose get_lock()
// yields a core\lock\lock, false (unavailable), or throws — driven by flags so
// every acquire()/execute()/release() branch is reachable. lock->release()
// records the release and can be made to throw for release()'s catch branch.

if (!class_exists('core\lock\lock', false)) {
    eval(<<<'PHP'
        namespace core\lock;

        class lock
        {
            public bool $released = false;

            public function __construct(public $key = 'resource') {}

            public function release()
            {
                if (!empty($GLOBALS['__middag_test_lock_release_throws'])) {
                    throw new \Exception('lock release failed');
                }
                $this->released = true;
                $GLOBALS['__middag_test_lock_released'] = true;

                return true;
            }
        }
        PHP);
}

if (!class_exists('core\lock\lock_config', false)) {
    eval(<<<'PHP'
        namespace core\lock;

        class lock_config
        {
            public static function get_lock_factory($type)
            {
                if (!empty($GLOBALS['__middag_test_lock_factory_throws'])) {
                    throw new \Exception('lock factory failed');
                }

                return new class {
                    public function get_lock($resource, $timeout, $maxlifetime = 86400)
                    {
                        if (!empty($GLOBALS['__middag_test_lock_get_throws'])) {
                            throw new \Exception('get_lock failed');
                        }

                        $GLOBALS['__middag_test_lock_maxlifetime'] = $maxlifetime;

                        if (!empty($GLOBALS['__middag_test_lock_unavailable']) || in_array($resource, $GLOBALS['__middag_test_locks_held'] ?? [], true)) {
                            return false;
                        }

                        return new \core\lock\lock($resource);
                    }
                };
            }
        }
        PHP);
}
