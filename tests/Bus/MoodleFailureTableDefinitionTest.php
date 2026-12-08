<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use DOMDocument;
use DOMElement;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Runtime\Container\MoodleHostEntryPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * The table comes from the consumer's `db/install.xml` and `db/upgrade.php`.
 * The definition the record gives parses as XMLDB, has the columns the
 * transport reads, and is the one the compile error prints.
 *
 * @internal
 */
#[CoversClass(MoodleFailureTransport::class)]
#[CoversClass(MoodleHostEntryPass::class)]
final class MoodleFailureTableDefinitionTest extends TestCase
{
    private const array COLUMNS = [
        'id' => ['int', '10', 'true'],
        'body' => ['text', null, 'true'],
        'headers' => ['text', null, 'true'],
        'transport' => ['char', '100', 'true'],
        'timecreated' => ['int', '10', 'true'],
        'availableat' => ['int', '10', 'true'],
    ];

    #[Test]
    public function theDefinitionOfTheRecordHasTheColumnsTheTransportReads(): void
    {
        $table = $this->table($this->recordXml());

        self::assertSame('local_example_failed', $table->getAttribute('NAME'));

        $fields = [];
        foreach ($table->getElementsByTagName('FIELD') as $field) {
            self::assertInstanceOf(DOMElement::class, $field);
            $fields[$field->getAttribute('NAME')] = [
                $field->getAttribute('TYPE'),
                $field->hasAttribute('LENGTH') ? $field->getAttribute('LENGTH') : null,
                $field->getAttribute('NOTNULL'),
            ];
        }

        self::assertSame(self::COLUMNS, $fields);

        $keys = $table->getElementsByTagName('KEY');
        self::assertSame(1, $keys->length);
        self::assertSame('id', $keys->item(0)?->getAttribute('FIELDS'));

        $indexes = [];
        foreach ($table->getElementsByTagName('INDEX') as $index) {
            self::assertInstanceOf(DOMElement::class, $index);
            $indexes[$index->getAttribute('NAME')] = $index->getAttribute('FIELDS');
        }

        self::assertSame(['timecreated' => 'timecreated', 'availableat' => 'availableat'], $indexes, 'the reads filter on availableat');
    }

    #[Test]
    public function theCompileErrorPrintsTheSameDefinition(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('middag.moodle.failure_table', 'local_example_failed');
        $container->setDefinition('messenger.transport.async', (new Definition('stdClass', ['moodle-adhoc://async']))->addTag('messenger.receiver', ['alias' => 'async']));

        try {
            (new MoodleHostEntryPass())->process($container);
            self::fail('The compile must fail without a failure transport.');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            $printed = substr($moodleConfigurationException->getMessage(), (int) strpos($moodleConfigurationException->getMessage(), '<TABLE'));

            self::assertSame($this->normalise($this->recordXml()), $this->normalise($printed));
        }
    }

    private function recordXml(): string
    {
        $record = (string) file_get_contents(__DIR__ . '/../../docs/decisions/MDL-027-messenger-host-receiver-and-scheduled-projection.md');

        self::assertSame(1, preg_match('#<TABLE NAME="local_example_failed".*?</TABLE>#s', $record, $matches));

        return $matches[0];
    }

    private function table(string $xml): DOMElement
    {
        $document = new DOMDocument();
        self::assertTrue($document->loadXML($xml));

        return $document->documentElement ?? self::fail('No table element.');
    }

    private function normalise(string $xml): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($xml));
    }
}
