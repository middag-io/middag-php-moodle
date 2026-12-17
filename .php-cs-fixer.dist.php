<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;
use PhpCsFixer\Runner\Parallel\ParallelConfigFactory;

$currentYear = date('Y');
$header = <<<"EOF"
middag-io/moodle — MIDDAG Moodle adapter.

@author      MIDDAG <opensource@middag.io>
@copyright   {$currentYear} MIDDAG (https://middag.io)
@license     Apache-2.0
EOF;

$finder = Finder::create()
    ->in([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    // PHPStan symbol stubs (scanFiles) are not real code; keep the fixer's
    // header/import rules off them.
    ->exclude('phpstan');

$cacheDir = __DIR__ . '/.cache';
if (!is_dir($cacheDir) && (!mkdir($cacheDir, 0755, true) && !is_dir($cacheDir))) {
    throw new RuntimeException(sprintf('Directory "%s" was not created', $cacheDir));
}

return (new Config())
    ->setCacheFile($cacheDir . '/php-cs-fixer.cache')
    ->setRiskyAllowed(true)
    ->setParallelConfig(ParallelConfigFactory::detect())
    ->setRules([
        '@PSR12' => true,
        '@PhpCsFixer' => true,

        'header_comment' => [
            'header' => $header,
            'comment_type' => 'PHPDoc',
            'location' => 'after_declare_strict',
            'separate' => 'both',
        ],

        'class_attributes_separation' => [
            'elements' => [
                'const' => 'one',
                'property' => 'one',
                'method' => 'one',
                'trait_import' => 'one',
                'case' => 'one',
            ],
        ],

        // `@PhpCsFixer` turns this on, and it injects a covers marker, rendered
        // as `#[CoversNothing]`, into every test class that carries none. That
        // attribute makes PHPUnit drop the coverage of the test, so an injected
        // marker silently lowers the line coverage the CI gate reads. A covers
        // marker here is written by hand, with the reason it is there; the
        // formatter writes none.
        'php_unit_test_class_requires_covers' => false,

        'concat_space' => ['spacing' => 'one'],
        'global_namespace_import' => true,

        'is_null' => false,
        'heredoc_to_nowdoc' => false,
        'multiline_whitespace_before_semicolons' => ['strategy' => 'no_multi_line'],
        'native_function_invocation' => false,
        'no_blank_lines_after_phpdoc' => false,
        'phpdoc_no_package' => false,
        'yoda_style' => false,

        'comment_to_phpdoc' => ['ignored_tags' => ['var', 'codeCoverageIgnore', 'codeCoverageIgnoreStart', 'codeCoverageIgnoreEnd']],
        'no_superfluous_phpdoc_tags' => false,
    ])
    ->setFinder($finder);
