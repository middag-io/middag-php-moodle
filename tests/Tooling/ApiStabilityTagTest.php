<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Tooling;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Proves the claims in API-STABILITY.md that every type in src/ carries
 * exactly one of the three stability tags, `@api`, `@internal` or
 * `@experimental`, and that the `@experimental` types are the closed list of
 * its "Experimental types" section: a type with no tag, with two, or an
 * experimental type the list does not name (or the other way round) fails here.
 *
 * @internal
 */
#[CoversNothing]
final class ApiStabilityTagTest extends TestCase
{
    private const array TAGS = ['api', 'internal', 'experimental'];

    #[Test]
    public function everyTypeInSrcCarriesExactlyOneStabilityTag(): void
    {
        $scanned = 0;
        $violations = [];

        foreach ($this->declarations() as $declaration) {
            ++$scanned;
            $tags = $this->tagsOf($declaration['docblock']);

            if (1 !== count($tags)) {
                $violations[] = $declaration['type'] . ([] === $tags ? ' has no tag' : ' has ' . implode(' and ', $tags));
            }
        }

        self::assertGreaterThan(0, $scanned, 'no type found in src/: the scan is broken');
        self::assertSame([], $violations, 'types that do not carry exactly one of @api / @internal / @experimental');
    }

    #[Test]
    public function theExperimentalTypesAreTheClosedListOfApiStability(): void
    {
        $tagged = [];

        foreach ($this->declarations() as $declaration) {
            if (['experimental'] === $this->tagsOf($declaration['docblock'])) {
                $tagged[] = $declaration['type'];
            }
        }

        sort($tagged);

        self::assertSame($this->listedExperimentalTypes(), $tagged, 'the @experimental tags in src/ and the "Experimental types" list of API-STABILITY.md differ');
    }

    /**
     * @return list<string>
     */
    private function tagsOf(string $docblock): array
    {
        return array_values(array_filter(self::TAGS, static fn (string $tag): bool => 1 === preg_match('/@' . $tag . '\b/', $docblock)));
    }

    /**
     * @return list<string>
     */
    private function listedExperimentalTypes(): array
    {
        $document = (string) file_get_contents(dirname(__DIR__, 2) . '/API-STABILITY.md');
        $start = strpos($document, "\n## Experimental types\n");
        self::assertNotFalse($start, 'API-STABILITY.md has no "## Experimental types" section');

        $end = strpos($document, "\n## ", $start + 1);
        $section = substr($document, $start, false === $end ? null : $end - $start);

        preg_match_all('/^- `(Middag\\\Moodle\\\[^`]+)`/m', $section, $matches);

        $types = $matches[1];
        sort($types);

        return $types;
    }

    /**
     * Named class-like declarations with the docblock that directly precedes
     * them (attributes and modifiers in between are allowed). Uses the PHP
     * tokenizer, so `::class`, anonymous classes and prose in comments never match.
     *
     * @return list<array{type: string, docblock: string}>
     */
    private function declarations(): array
    {
        $declarations = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src'));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }

            $namespace = '';
            $docblock = '';
            $previous = null;
            $tokens = token_get_all((string) file_get_contents($file->getPathname()));

            foreach ($tokens as $index => $token) {
                if (!is_array($token)) {
                    if (';' === $token || '{' === $token || '}' === $token) {
                        $docblock = '';
                    }

                    continue;
                }

                if (T_WHITESPACE === $token[0] || T_ATTRIBUTE === $token[0]) {
                    continue;
                }

                if (T_DOC_COMMENT === $token[0]) {
                    $docblock = $token[1];
                } elseif (T_NAMESPACE === $token[0]) {
                    $namespace = $this->readName($tokens, $index + 1);
                } elseif (in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true) && T_DOUBLE_COLON !== $previous && T_NEW !== $previous) {
                    $name = $this->readName($tokens, $index + 1);
                    $declarations[] = ['type' => ('' === $namespace ? '' : $namespace . '\\') . $name, 'docblock' => $docblock];
                    $docblock = '';
                }

                $previous = $token[0];
            }
        }

        return $declarations;
    }

    /**
     * First identifier or qualified name after $from.
     *
     * @param list<array{int, string, int}|string> $tokens
     */
    private function readName(array $tokens, int $from): string
    {
        $name = '';
        $nameTokens = [T_STRING, T_NAME_QUALIFIED];

        for ($i = $from, $count = count($tokens); $i < $count; ++$i) {
            $token = $tokens[$i];
            if (is_array($token) && in_array($token[0], $nameTokens, true)) {
                $name .= $token[1];

                continue;
            }

            if ('' !== $name || !is_array($token) || T_WHITESPACE !== $token[0]) {
                break;
            }
        }

        return $name;
    }
}
