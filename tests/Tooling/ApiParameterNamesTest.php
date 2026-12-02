<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Tooling;

use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Parameter names of `@api` methods are part of the contract (callers may pass
 * named arguments), so they follow one convention: camelCase, never an
 * underscore. Moodle-style ids written as one lowercase word (`$userid`,
 * `$courseid`, `$contextid`) have no underscore and stay as Moodle spells them.
 *
 * The sources are parsed, not loaded: loading some adapter classes needs a
 * Moodle installation.
 *
 * @internal
 */
#[CoversNothing]
final class ApiParameterNamesTest extends TestCase
{
    #[Test]
    public function noApiMethodTakesAParameterWithAnUnderscore(): void
    {
        $parser = (new ParserFactory())->createForHostVersion();
        $finder = new NodeFinder();
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src'));
        $apiTypes = 0;
        $offending = [];

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }

            $ast = $parser->parse((string) file_get_contents($file->getPathname())) ?? [];
            $namespace = $finder->findFirstInstanceOf($ast, Namespace_::class);
            $prefix = $namespace instanceof Namespace_ && $namespace->name instanceof Name ? $namespace->name->toString() . '\\' : '';

            /** @var list<ClassLike> $types */
            $types = $finder->findInstanceOf($ast, ClassLike::class);

            foreach ($types as $type) {
                if (!$type->name instanceof Identifier || 1 !== preg_match('/@api\b/', (string) $type->getDocComment()?->getText())) {
                    continue;
                }

                ++$apiTypes;

                foreach ($type->getMethods() as $method) {
                    if ($method->isPrivate()) {
                        continue;
                    }

                    foreach ($method->getParams() as $param) {
                        $name = $param->var instanceof Variable && is_string($param->var->name) ? $param->var->name : '';

                        if (str_contains($name, '_')) {
                            $offending[] = $prefix . $type->name->toString() . '::' . $method->name->toString() . '($' . $name . ')';
                        }
                    }
                }
            }
        }

        self::assertGreaterThan(0, $apiTypes, 'no @api type found: the scan is broken');
        sort($offending);
        self::assertSame([], $offending, 'parameters of @api methods must be camelCase');
    }
}
