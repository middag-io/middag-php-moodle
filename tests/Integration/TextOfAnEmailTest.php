<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use Middag\Moodle\Mail\MoodleMailTransport;
use Middag\Moodle\Tests\Integration\Fixture\MailSink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Email;

/**
 * The text of an e-mail that Moodle sent, read where it arrived.
 *
 * @internal
 */
#[CoversClass(MoodleMailTransport::class)]
#[Group('mail-sink')]
final class TextOfAnEmailTest extends TestCase
{
    private const string SUBJECT = 'Ana <3 & Bob: ação &lt;';

    protected function setUp(): void
    {
        MailSink::clear();
    }

    #[Test]
    #[DataProvider('texts')]
    public function theTextArrivesAsItWasWritten(string $text): void
    {
        $arrived = $this->send((new Email())->text($text));

        self::assertSame($text, $arrived['text']);
        self::assertSame(self::SUBJECT, $arrived['subject']);
        // With no HTML of its own, Moodle makes one of the text.
        self::assertStringContainsString(htmlspecialchars(explode("\n", $text)[0], ENT_NOQUOTES), $arrived['html']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function texts(): iterable
    {
        yield 'a name with its address' => ['Hello Ana <ana@example.org>, welcome'];

        yield 'signs that open a tag or an entity' => ['Ana <3 & Bob, 1 < 2 > 0, R&D'];

        yield 'lines' => ["First line\nSecond line\n\nA new paragraph"];

        yield 'accents' => ['Ação concluída, José: "é você"'];

        yield 'a link' => ['Open https://example.org/a?b=1&c=2 to go on'];

        yield 'an entity that somebody wrote' => ['Write &lt; for the sign < and &amp;lt; for the entity'];
    }

    #[Test]
    public function theHtmlArrivesAsItIsAndTheTextMadeFromItIsReadable(): void
    {
        $html = '<p>Hello <b>Ana</b> &lt;ana@example.org&gt; &amp; Bob</p>';

        $arrived = $this->send((new Email())->html($html));
        self::assertStringContainsString($html, $arrived['html']);
        self::assertSame('Hello Ana <ana@example.org> & Bob', $arrived['text']);

        $arrived = $this->send((new Email())->html($html)->text('Ana <ana@example.org>'));
        self::assertStringContainsString($html, $arrived['html']);
        self::assertSame('Ana <ana@example.org>', $arrived['text']);
        self::assertSame(self::SUBJECT, $arrived['subject']);
    }

    /**
     * @return array{text: string, html: string, subject: string}
     */
    private function send(Email $email): array
    {
        MailSink::clear();
        (new MoodleMailTransport())->send($email->from('noreply@example.com')->to('ana@example.org')->subject(self::SUBJECT));

        $id = json_decode(MailSink::ask('GET'), true, flags: JSON_THROW_ON_ERROR)['messages'][0]['ID'];
        $message = json_decode(MailSink::ask('GET', '/api/v1/message/' . $id), true, flags: JSON_THROW_ON_ERROR);

        return [
            'text' => trim(str_replace("\r\n", "\n", $message['Text'])),
            'html' => str_replace("\r\n", "\n", $message['HTML']),
            'subject' => $message['Subject'],
        ];
    }
}
