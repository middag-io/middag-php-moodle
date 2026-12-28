<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Domain\Message;

use core\exception\moodle_exception;
use core\message\message;
use core\url as moodle_url;
use InvalidArgumentException;
use Middag\Moodle\Domain\Message\Contract\MessageServiceInterface;
use Middag\Moodle\Exception\EmailNotSentException;
use Middag\Moodle\Support\ConfigSupport;
use Middag\Moodle\Support\CourseSupport;
use Middag\Moodle\Support\HtmlWriterSupport;
use Middag\Moodle\Support\LangSupport;
use Middag\Moodle\Support\MessageSupport;
use Middag\Moodle\Support\NotificationSupport;
use Middag\Moodle\Support\UrlSupport;
use Middag\Moodle\Support\UserSupport;
use stored_file;

/**
 * Message Service.
 *
 * Facade for Moodle's messaging and email subsystems with token replacement support.
 *
 * @api
 *
 * @see MessageServiceInterface
 */
final readonly class MessageService implements MessageServiceInterface
{
    /**
     * Default message provider name, used when no provider name is passed to
     * the constructor. Value-free default: a host whose plugin registers a
     * differently named provider in its `db/messages.php` passes that name as
     * the `providerName` constructor argument (mirrors
     * {@see NotificationSupport::defaultMessageName()}).
     */
    public const string NAME = 'system_message';

    /**
     * @param string $providerName Message provider name (the `name` key of the
     *                             provider declared in the component's
     *                             `db/messages.php`) set on every prepared message;
     *                             must be non-empty and match `/^[a-z0-9_]+$/`,
     *                             the shape Moodle gives provider names
     *
     * @throws InvalidArgumentException when $providerName is empty or has a
     *                                  character outside `[a-z0-9_]`
     */
    public function __construct(
        private string $component,
        private string $providerName = self::NAME,
    ) {
        if (preg_match('/^[a-z0-9_]+$/D', $providerName) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Message provider name must be non-empty and match /^[a-z0-9_]+$/, "%s" given.',
                addcslashes($providerName, "\0..\37\177"),
            ));
        }
    }

    /**
     * Message provider name set on every prepared message.
     */
    public function providerName(): string
    {
        return $this->providerName;
    }

    /**
     * Send an email message using Moodle's mailer.
     *
     * The subject and body are sent as given. `[[...]]` placeholders are not
     * substituted here: a body usually arrives with values from outside already
     * in it (a form answer, a webhook field), and substituting after that let
     * such a value pull site data into the message. A caller that wants the
     * placeholders substitutes them itself, with {@see self::prepareText()},
     * before it adds any outside value.
     *
     * @param mixed              $from        Sender descriptor (user or address)
     * @param mixed              $to          Recipient descriptor (user or address)
     * @param string             $subject     Email subject
     * @param string             $text        Email body (HTML)
     * @param int                $courseid    Unused; kept for the contract's signature
     * @param null|stored_file[] $attachments Optional attachment list
     *
     * @throws EmailNotSentException when Moodle's mailer refuses the message
     */
    public function email(mixed $from, mixed $to, string $subject, string $text, int $courseid = 0, ?array $attachments = null): void
    {
        $attachment = '';
        $attachname = '';

        if (is_array($attachments)) {
            $file = array_shift($attachments);
            // Ensure temp directory is within request lifespan
            if ($file instanceof stored_file) {
                [$attachment, $attachname] = MessageSupport::createTempAttachment($file);
            }
        }

        if (!MessageSupport::email($to, $from, $subject, $text, HtmlWriterSupport::htmlToText($text), $attachment, $attachname)) {
            throw new EmailNotSentException('Moodle refused to send the e-mail.');
        }
    }

    /**
     * Send an in-app message.
     *
     * @param mixed  $from     Sender descriptor (user or address)
     * @param mixed  $to       Recipient descriptor (user or address)
     * @param string $subject  Message subject
     * @param string $text     Message body (HTML)
     * @param int    $courseid Course context
     *
     * @return mixed Result from Moodle messaging API
     *
     * @throws moodle_exception
     */
    public function message(mixed $from, mixed $to, string $subject, string $text, int $courseid = 0): mixed
    {
        if ($courseid === 0) {
            $courseid = ConfigSupport::getSiteId();
        }

        $course = CourseSupport::getCourse($courseid);

        [$text, $heading, $subject] = $this->substitute($this->prepareText($course, $to), $text, $subject);

        $message = $this->prepare($from, $to, $subject, HtmlWriterSupport::tag('h5', $heading) . $text);
        $message->notification = 0;

        return MessageSupport::send($message);
    }

    /**
     * Send a notification (non-reply) message.
     *
     * @param mixed       $from     Sender descriptor
     * @param mixed       $to       Recipient descriptor
     * @param string      $subject  Notification subject
     * @param string      $text     Notification body (HTML)
     * @param int         $courseid Course context
     * @param null|mixed  $url      Optional context URL
     * @param null|string $urlname  Optional URL label
     *
     * @return mixed Result from Moodle messaging API
     *
     * @throws moodle_exception
     */
    public function notification(mixed $from, mixed $to, string $subject, string $text, int $courseid = 0, mixed $url = null, ?string $urlname = null): mixed
    {
        if ($courseid === 0) {
            $courseid = ConfigSupport::getSiteId();
        }

        $course = CourseSupport::getCourse($courseid);

        [$text, , $subject] = $this->substitute($this->prepareText($course?->asStdClass(), $to), $text, $subject);

        // Moodle shows the small text of a notification as plain text.
        $message = $this->build($from, $to, $subject, $text, HtmlWriterSupport::htmlToText($text), $course?->getId() ?? $courseid);
        $message->userfrom = MessageSupport::getNoreplyUser();
        $message->notification = 1;

        if ($url instanceof moodle_url) {
            $message->contexturl = $url->out(false);
        } elseif (is_string($url) && $url !== '') {
            $message->contexturl = $url;
        }

        if (!in_array($urlname, [null, '', '0'], true)) {
            $message->contexturlname = $urlname;
        }

        return MessageSupport::send($message);
    }

    /**
     * Prepare a core message payload.
     *
     * @param mixed  $from     Sender descriptor
     * @param mixed  $to       Recipient descriptor
     * @param string $subject  Message subject
     * @param string $text     Message body (HTML)
     * @param int    $courseid Course context
     *
     * @return message
     */
    public function prepare(mixed $from, mixed $to, string $subject, string $text, int $courseid = 0): message
    {
        return $this->build($from, $to, $subject, $text, $text, $courseid);
    }

    /**
     * Retrieve the conversation identifier for a prepared message.
     */
    public function getConversationId(mixed $message): int
    {
        return MessageSupport::getConversationId($message);
    }

    /**
     * Build placeholder replacements for user/course context.
     *
     * The values are for an HTML body: the names of the person, the course and
     * the site are escaped, and the links are ready.
     *
     * @param mixed $course Course reference
     * @param mixed $user   User reference
     *
     * @return array<string, mixed>
     *
     * @throws moodle_exception
     */
    public function prepareText(mixed $course, mixed $user): array
    {
        $site_info = ConfigSupport::getSiteInfo();

        if (!$course) {
            $course = get_site();
        }

        $forgotpasswordurl = ConfigSupport::getGlobal('forgottenpasswordurl');
        if (empty($forgotpasswordurl)) {
            $forgotpasswordurl = new moodle_url('/login/forgot_password.php');
        }

        $supportemail = ConfigSupport::getGlobal('supportemail');
        $mailto = 'mailto:' . $supportemail;
        $coursename = s($course->fullname);
        $sitename = s($site_info->fullname);

        return [
            '[[username]]' => s($user->username),
            '[[firstname]]' => s($user->firstname),
            '[[lastname]]' => s($user->lastname),
            '[[fullname]]' => s(UserSupport::fullname($user)),
            '[[coursename]]' => $coursename,
            '[[courselink]]' => HtmlWriterSupport::link(UrlSupport::course((int) $course->id), $coursename),
            '[[courseurl]]' => UrlSupport::course((int) $course->id)->out(false),
            '[[sitename]]' => $sitename,
            '[[sitelink]]' => HtmlWriterSupport::link(UrlSupport::home(), $sitename),
            '[[forgotpasswordlink]]' => HtmlWriterSupport::link($forgotpasswordurl, (string) LangSupport::get('forgotpassword', $this->component)),
            '[[forgotpasswordurl]]' => $forgotpasswordurl instanceof moodle_url ? $forgotpasswordurl->out() : $forgotpasswordurl,
            '[[supportemail]]' => $supportemail,
            '[[supportemailmailto]]' => $mailto,
        ];
    }

    /**
     * {@see self::prepare()}, with the small text apart.
     */
    private function build(mixed $from, mixed $to, string $subject, string $text, string $small, int $courseid): message
    {
        if ($courseid === 0) {
            $courseid = ConfigSupport::getSiteId();
        }

        $message = MessageSupport::createMessage();
        $message->component = $this->component;
        $message->name = $this->providerName;
        $message->userfrom = $from;
        $message->userto = $to;
        $message->subject = $subject;
        $message->smallmessage = $small;
        $message->fullmessage = HtmlWriterSupport::htmlToText($text);
        $message->fullmessagehtml = $text;
        $message->fullmessageformat = FORMAT_HTML;
        $message->courseid = $courseid;

        $message->convid = MessageSupport::getConversationId($message);

        return $message;
    }

    /**
     * The body and the two forms of the subject: the one for HTML, and the one
     * for the subject line, where a name is written as it is.
     *
     * @param array<string, mixed> $data what {@see self::prepareText()} gives
     *
     * @return array{string, string, string} body, heading, subject
     */
    private function substitute(array $data, string $text, string $subject): array
    {
        $names = array_flip(['[[username]]', '[[firstname]]', '[[lastname]]', '[[fullname]]', '[[coursename]]', '[[sitename]]']);
        $html = array_map(strval(...), $data);
        $plain = $html;

        foreach (array_intersect_key($html, $names) as $key => $value) {
            $plain[$key] = htmlspecialchars_decode($value, ENT_QUOTES);
        }

        return [strtr($text, $html), strtr($subject, $html), strtr($subject, $plain)];
    }
}
