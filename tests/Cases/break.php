<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// composer test:cases:break -- [<set>...]
//
// Breaks the library on purpose, one point at a time, in a copy, and says which
// cases notice. With no set, it goes through all of them. A break that no test
// sees makes the command end with 1, and so does one that a case named in its
// 'by' does not see. It takes minutes, so it is not in the CI.
// The pages and the processes of the site read the library too, so there is one
// copy, the plugin points to it, and the breaks run one after the other.

$root = dirname(__DIR__, 2);
$folderOf = static fn (string $set): string => str_replace('-', '', ucwords($set, '-'));
$all = array_map(static fn (SimpleXMLElement $suite): string => (string) $suite['name'], simplexml_load_file(__DIR__ . '/phpunit.xml')->xpath('//testsuite[directory]'));
$sets = array_slice($argv, 1) ?: $all;

if (array_diff($sets, $all) !== []) {
    fwrite(STDERR, 'The sets are: ' . implode(', ', $all) . "\n");

    exit(2);
}

$moodle = (string) getenv('MIDDAG_MOODLE_ROOT');
$link = (is_dir("{$moodle}/public") ? "{$moodle}/public" : $moodle) . '/local/cases/vendor';

if (!is_link($link)) {
    fwrite(STDERR, "The cases need a site: tests/Cases/README.md says how.\n");

    exit(2);
}

$work = sys_get_temp_dir() . '/middag-breaks-' . bin2hex(random_bytes(4));
$point = static function (string $vendor) use ($link): void {
    @unlink("{$link}.new");
    symlink($vendor, "{$link}.new");
    rename("{$link}.new", $link);
};
mkdir($work);
register_shutdown_function(static function () use ($work, $point, $root): void {
    $point("{$root}/vendor");
    exec('rm -rf ' . escapeshellarg($work));
});

if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGINT, static fn (): never => exit(130));
    pcntl_signal(SIGTERM, static fn (): never => exit(143));
}

exec(sprintf('cd %s && cp -R composer.json src tests vendor %s', escapeshellarg($root), escapeshellarg($work)), $output, $code);

if ($code !== 0) {
    fwrite(STDERR, "The library was not copied.\n");

    exit(2);
}

$point("{$work}/vendor");

$failing = static function (string $set) use ($work): array {
    $log = "{$work}/log.xml";
    @unlink($log);
    exec(sprintf('cd %s && %s vendor/bin/phpunit --configuration=tests/Cases/phpunit.xml --testsuite %s --log-junit %s 2>&1', escapeshellarg($work), escapeshellarg(PHP_BINARY), escapeshellarg($set), escapeshellarg($log)), $output);

    if (!is_file($log)) {
        fwrite(STDERR, implode("\n", $output) . "\n");

        exit(2);
    }

    $names = [];

    foreach (simplexml_load_file($log)->xpath('//testcase[failure or error]') as $test) {
        preg_match('/data set "([^"]+)"/', (string) $test['name'], $match);
        $names[] = $match[1] ?? (string) $test['name'];
    }

    return $names;
};

$unseen = 0;

foreach ($sets as $set) {
    $breaks = __DIR__ . "/{$folderOf($set)}/breaks.php";

    if (!is_file($breaks)) {
        echo "{$set}: no breaks\n";

        continue;
    }

    echo "{$set}\n";
    $before = $failing($set);

    if ($before !== []) {
        fwrite(STDERR, 'The whole library does not pass, so there is nothing to compare: ' . implode(', ', $before) . "\n");

        exit(2);
    }

    // Each break is a list of changes: a rule with two barriers falls only when both do.
    // 'by' has the cases that have to notice, for a case that another one could hide.
    foreach (require $breaks as $name => $changes) {
        $by = $changes['by'] ?? [];
        unset($changes['by']);
        $whole = [];

        foreach ($changes as [$path, $from, $to]) {
            $source = (string) file_get_contents("{$work}/{$path}");
            $whole[$path] ??= $source;

            if (substr_count($source, $from) !== 1) {
                fwrite(STDERR, "The break does not apply: {$name}\n");

                exit(2);
            }

            file_put_contents("{$work}/{$path}", str_replace($from, $to, $source));
        }

        $noticed = $failing($set);

        foreach ($whole as $path => $source) {
            file_put_contents("{$work}/{$path}", $source);
        }

        // With a path, a case has the path after its code.
        $blind = array_filter($by, static fn (string $id): bool => array_filter($noticed, static fn (string $case): bool => $case === $id || str_starts_with($case, "{$id} ")) === []);
        $unseen += $noticed === [] || $blind !== [] ? 1 : 0;
        echo match (true) {
            $noticed === [] => "  NOBODY SAW: {$name}\n",
            $blind !== [] => '  NOT SEEN BY ' . implode(', ', $blind) . ": {$name} -> " . implode(', ', $noticed) . "\n",
            default => "  seen: {$name} -> " . implode(', ', $noticed) . "\n",
        };
    }
}

exit($unseen === 0 ? 0 : 1);
