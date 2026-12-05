<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_oksigeniamarandu\local\mail;

/**
 * A mail of a mailbox as the server describes it (its structure read by the client of Moodle, as it comes from Gmail):
 * who writes and its subject decoded, the text and the HTML that are not attachments, only those fetched, the names of
 * the attachments, and what a machine wrote.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\mail\imap_box
 */
#[\PHPUnit\Framework\Attributes\CoversClass(imap_box::class)]
final class imap_box_test extends \advanced_testcase {
    /**
     * The client of Moodle, or the test is skipped where Moodle has none.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $folder = $CFG->dirroot . '/' . $CFG->admin . '/tool/messageinbound/roundcube/';
        if (!file_exists($folder . 'rcube_imap_generic.php')) {
            $this->markTestSkipped('This Moodle has no IMAP client.');
        }
        foreach (
            ['rcube_charset.php', 'rcube_imap_generic.php', 'rcube_message_header.php', 'rcube_mime.php',
            'rcube_result_index.php', 'rcube_utils.php'] as $file
        ) {
            require_once($folder . $file);
        }
    }

    /**
     * A mailbox whose server gives this mail, and what it was asked for.
     *
     * @param \rcube_message_header $header
     * @param array $bodies The bodies of the parts, by section.
     * @param array $asked Filled with the parts asked for: section and encoding.
     * @return imap_box
     */
    private function box(\rcube_message_header $header, array $bodies, array &$asked): imap_box {
        // The client of Moodle names its methods in its own way.
        // phpcs:disable moodle.NamingConventions.ValidFunctionName
        $client = new class ($header, $bodies, $asked) {
            /** @var \rcube_message_header */
            private $header;

            /** @var array */
            private $bodies;

            /** @var array */
            private $asked;

            /**
             * A server with one mail.
             *
             * @param \rcube_message_header $header
             * @param array $bodies
             * @param array $asked
             */
            public function __construct($header, array $bodies, array &$asked) {
                $this->header = $header;
                $this->bodies = $bodies;
                $this->asked = &$asked;
            }

            /**
             * Its headers and structure.
             *
             * @return array
             */
            public function fetchHeaders(): array {
                return [5 => $this->header];
            }

            /**
             * Parts, as the server gives them.
             *
             * @param string $mailbox
             * @param int $uid
             * @param bool $isuid
             * @param array $items
             * @return array
             */
            public function fetch($mailbox, $uid, $isuid, array $items): array {
                $this->asked[] = $items;
                $out = new \stdClass();
                foreach ($items as $item) {
                    $section = substr($item, strlen('BODY.PEEK['), -1);
                    $out->bodypart[$section] = $this->bodies[$section] ?? null;
                }
                return [5 => $out];
            }

            /**
             * Closes.
             */
            public function closeConnection(): void {
            }
        };
        // phpcs:enable moodle.NamingConventions.ValidFunctionName
        $box = new imap_box('imap.example.org:993', 'cocina@example.org', 'secret');
        \Closure::bind(function () use ($client) {
            $this->client = $client;
        }, $box, imap_box::class)();
        return $box;
    }

    /**
     * A structure as the server writes it, read by the client.
     *
     * @param string $raw
     * @return array
     */
    private static function structure(string $raw): array {
        return \rcube_imap_generic::tokenizeResponse($raw, 1);
    }

    /**
     * An answer from Gmail: text and HTML, with a PDF attached.
     */
    public function test_answer(): void {
        $header = new \rcube_message_header();
        $header->from = '=?UTF-8?Q?Ana_P=C3=A9rez?= <Ana@Example.com>';
        $header->subject = '=?UTF-8?Q?Re:_Bienvenida_al_comedor?=';
        $header->messageID = '<CAB12@mail.gmail.com>';
        $header->timestamp = 1796407200;
        $header->others = ['auto-submitted' => 'no'];
        $header->bodystructure = self::structure('((("TEXT" "PLAIN" ("CHARSET" "UTF-8") NIL NIL "QUOTED-PRINTABLE" 120 4 NIL NIL '
            . 'NIL)("TEXT" "HTML" ("CHARSET" "UTF-8") NIL NIL "QUOTED-PRINTABLE" 400 8 NIL NIL NIL) "ALTERNATIVE" ("BOUNDARY" "a") '
            . 'NIL NIL)("APPLICATION" "PDF" ("NAME" "informe.pdf") "<f_1>" NIL "BASE64" 1000 NIL ("ATTACHMENT" ("FILENAME" '
            . '"informe.pdf")) NIL) "MIXED" ("BOUNDARY" "b") NIL NIL)');
        $asked = [];
        $mail = $this->box($header, ['1.1' => "S=C3=AD, se queda.\n", '1.2' => '<p>S=C3=AD, se queda.</p>'], $asked)->message(5);
        $this->assertSame([
            'uid' => 5,
            'messageid' => 'CAB12@mail.gmail.com',
            'email' => 'ana@example.com',
            'name' => 'Ana Pérez',
            'subject' => 'Re: Bienvenida al comedor',
            'time' => 1796407200,
            'text' => "Sí, se queda.\n",
            'html' => '<p>Sí, se queda.</p>',
            'files' => ['informe.pdf'],
            'attachments' => [['name' => 'informe.pdf', 'mime' => 'application/pdf', 'size' => 1000, 'section' => '2',
                'encoding' => 'base64']],
            'auto' => false,
            'report' => '',
            'returned' => '',
        ], $mail);
        // Only the text and the HTML are fetched, without marking them as read; never the attachment.
        $this->assertSame([['BODY.PEEK[1.1]'], ['BODY.PEEK[1.2]']], $asked);
    }

    /**
     * An answer of holidays in one part, in Latin-1: its text in UTF-8, written by a machine.
     */
    public function test_holidays(): void {
        $header = new \rcube_message_header();
        $header->from = '"Luis, de vacaciones" <Luis@Example.com>';
        $header->subject = 'Fuera de la oficina';
        $header->timestamp = 1796407200;
        $header->others = ['auto-submitted' => 'auto-replied'];
        $header->bodystructure = self::structure('("TEXT" "PLAIN" ("CHARSET" "ISO-8859-1") NIL NIL "8BIT" 30 2 NIL NIL NIL)');
        $asked = [];
        $mail = $this->box($header, ['1' => "Vuelvo el d\xEDa 9."], $asked)->message(5);
        $this->assertSame(
            ['luis@example.com', 'Luis, de vacaciones', '', 'Vuelvo el día 9.', '', [], true],
            [$mail['email'], $mail['name'], $mail['messageid'], $mail['text'], $mail['html'], $mail['files'], $mail['auto']]
        );
        $this->assertSame([['BODY.PEEK[1]']], $asked);
    }

    /**
     * A mail that came back, as Gmail writes it: its text for a person, the report of delivery and the mail itself, of
     * which only the headers are fetched.
     */
    public function test_report(): void {
        $header = new \rcube_message_header();
        $header->from = 'Mail Delivery Subsystem <mailer-daemon@googlemail.com>';
        $header->subject = 'Delivery Status Notification (Failure)';
        $header->timestamp = 1796407200;
        $header->others = [];
        $header->bodystructure = self::structure('(((("TEXT" "PLAIN" ("CHARSET" "UTF-8") NIL NIL "7BIT" 300 8 NIL NIL NIL)'
            . '("TEXT" "HTML" ("CHARSET" "UTF-8") NIL NIL "QUOTED-PRINTABLE" 2000 40 NIL NIL NIL) "ALTERNATIVE" ("BOUNDARY" "x")'
            . ' NIL NIL)("IMAGE" "PNG" ("NAME" "icon.png") "<icon.png>" NIL "BASE64" 1000 NIL ("INLINE" ("FILENAME" "icon.png"))'
            . ' NIL) "RELATED" ("BOUNDARY" "y") NIL NIL)("MESSAGE" "DELIVERY-STATUS" NIL NIL NIL "7BIT" 400 NIL NIL NIL NIL)'
            . '("MESSAGE" "RFC822" NIL NIL NIL "7BIT" 5000 ("Sat, 5 Dec 2026 05:00:00 +0000" "El comedor" ((NIL NIL "cocina" '
            . '"example.org")) ((NIL NIL "cocina" "example.org")) ((NIL NIL "cocina" "example.org")) ((NIL NIL "ana" '
            . '"example.com")) NIL NIL NIL "<mrd-5.abc@example.org>") ("TEXT" "PLAIN" ("CHARSET" "UTF-8") NIL NIL "7BIT" 10 1 NIL'
            . ' NIL NIL) 120 NIL NIL NIL NIL) "REPORT" ("BOUNDARY" "z" "REPORT-TYPE" "delivery-status") NIL NIL)');
        $report = "Reporting-MTA: dns; googlemail.com\r\n\r\nFinal-Recipient: rfc822; ana@example.com\r\nAction: failed\r\n"
            . "Status: 5.1.1\r\n";
        $returned = "From: Cocina <cocina@example.org>\r\nMessage-ID: <mrd-5.abc@example.org>\r\nSubject: El comedor\r\n\r\n";
        $asked = [];
        $mail = $this->box($header, ['1.1.1' => 'No se ha podido entregar.', '1.1.2' => '<p>No se ha podido entregar.</p>',
            '2' => $report, '3.HEADER' => $returned], $asked)->message(5);
        $this->assertSame(
            ['mailer-daemon@googlemail.com', 'No se ha podido entregar.', ['icon.png'], true, $report, $returned],
            [$mail['email'], $mail['text'], $mail['files'], $mail['auto'], $mail['report'], $mail['returned']]
        );
        $this->assertSame([['BODY.PEEK[1.1.1]'], ['BODY.PEEK[1.1.2]'], ['BODY.PEEK[2]'], ['BODY.PEEK[3.HEADER]']], $asked);
        $this->assertSame([['email' => 'ana@example.com', 'status' => '5.1.1', 'said' => '']], events::failures($mail['report']));
    }
}
