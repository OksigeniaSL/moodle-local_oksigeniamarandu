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

use local_oksigeniamarandu\api;
use local_oksigeniamarandu\local\listening_plugin;

/**
 * The answers to the mails of a tool, read from its mailbox: only what arrived from its day, once each, matched to the
 * last mail of the tool to that address, without what they quote, and told to the tool.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\mail\inbox
 * @covers     \local_oksigeniamarandu\local\mail\events
 */
#[\PHPUnit\Framework\Attributes\CoversClass(inbox::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(events::class)]
final class inbox_test extends \advanced_testcase {
    /** The plugin, which listens here as a tool. */
    private const C = 'local_oksigeniamarandu';

    /** A Friday of December at 19:00, in Madrid. */
    private const NOW = 1796407200;

    /** @var array The mails of the mailbox, by number. */
    public array $messages = [];

    /** @var int The number the server gives the inbox. */
    public int $validity = 7;

    /** @var string|null What goes wrong when it opens. */
    public ?string $fail = null;

    /** @var array The logins: host, user and password. */
    public array $logins = [];

    /** @var string[] The folders opened. */
    public array $folders = [];

    /** @var string[] The folders the mailbox does not have. */
    public array $missing = [];

    /** @var int[] The mails fetched, by number. */
    public array $fetched = [];

    /**
     * A mailbox in memory.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid');
        require_once(__DIR__ . '/../fixtures/listening_plugin.php');
        require_once(__DIR__ . '/../fixtures/listening_plugin_lib.php');
        listening_plugin::forget();
        $test = $this;
        inbox::fake_for_tests(function (string $host, string $user, string $password) use ($test) {
            $test->logins[] = [$host, $user, $password];
            return new class ($test) {
                /** @var inbox_test */
                private $test;

                /**
                 * The mailbox of a test.
                 *
                 * @param inbox_test $test
                 */
                public function __construct($test) {
                    $this->test = $test;
                }

                /**
                 * Opens, or says why not.
                 *
                 * @return string|null
                 */
                public function open(): ?string {
                    return $this->test->fail;
                }

                /**
                 * Opens a folder, to read.
                 *
                 * @param string $name
                 * @return bool
                 */
                public function folder(string $name): bool {
                    $this->test->folders[] = $name;
                    return !in_array($name, $this->test->missing, true);
                }

                /**
                 * Its number.
                 *
                 * @return int
                 */
                public function validity(): int {
                    return $this->test->validity;
                }

                /**
                 * From a day on, without those from an address.
                 *
                 * @param int $time
                 * @param string $notfrom
                 * @return int[]
                 */
                public function since(int $time, string $notfrom = ''): array {
                    return array_keys(array_filter($this->test->messages, fn($mail) => $mail['time'] >= $time
                        && ($notfrom === '' || \core_text::strtolower($mail['email']) !== \core_text::strtolower($notfrom))));
                }

                /**
                 * After one, without those from an address.
                 *
                 * @param int $uid
                 * @param string $notfrom
                 * @return int[]
                 */
                public function after(int $uid, string $notfrom = ''): array {
                    return array_values(array_filter(array_keys($this->test->messages), fn($one) => $one > $uid
                        && ($notfrom === ''
                            || \core_text::strtolower($this->test->messages[$one]['email']) !== \core_text::strtolower($notfrom))));
                }

                /**
                 * One.
                 *
                 * @param int $uid
                 * @return array|null
                 */
                public function message(int $uid): ?array {
                    $this->test->fetched[] = $uid;
                    return $this->test->messages[$uid] ?? null;
                }

                /**
                 * The bytes of an attachment.
                 *
                 * @param int $uid
                 * @param array $attachment
                 * @return string|null
                 */
                public function attachment(int $uid, array $attachment): ?string {
                    return $attachment['data'] ?? null;
                }

                /**
                 * Closes.
                 */
                public function close(): void {
                }
            };
        });
    }

    /**
     * The mailbox of the tests goes.
     */
    protected function tearDown(): void {
        inbox::fake_for_tests(null);
        mailer::fake_relay_for_tests(null);
        parent::tearDown();
    }

    /**
     * A mail of the mailbox.
     *
     * @param int $uid
     * @param string $email
     * @param string $text
     * @param int $time
     * @param array $more
     * @return array
     */
    private function mail(int $uid, string $email, string $text, int $time, array $more = []): array {
        return $more + ['uid' => $uid, 'messageid' => 'm' . $uid . '@example.com', 'email' => $email, 'name' => 'Ana Pérez',
            'subject' => 'Re: El comedor', 'time' => $time, 'text' => $text, 'html' => '', 'files' => [], 'auto' => false];
    }

    /**
     * Opened before kept; read from its day, once each, matched, without what it quotes, and told; read again from
     * where it stopped; the server numbering again does not bring them twice; and what goes wrong is kept.
     */
    public function test_read(): void {
        global $DB;
        $sink = $this->redirectEmails();
        // The tool wrote to Ana yesterday.
        $this->assertSame('site', api::mail('ana@example.com', 'El comedor', '<p>Hola</p>', '', [], ['component' => self::C,
            'ref' => 'welcome']));
        $sink->close();
        $sent = $DB->get_record(mailer::TABLE, ['email' => 'ana@example.com']);
        $DB->set_field(mailer::TABLE, 'timesent', self::NOW - DAYSECS, ['id' => $sent->id]);
        $day = usergetmidnight(self::NOW);
        $gmail = "Sí, se queda al comedor.\nGracias.\n\nEl vie, 4 dic 2026 a las 18:00, Colegio (<\n"
            . "avisos@example.net>) escribió:\n> Hola\n> ¿Se queda?";
        $this->messages = [
            3 => $this->mail(3, 'luis@example.com', 'De antes', $day - HOURSECS),
            5 => $this->mail(5, 'Ana@Example.com', $gmail, self::NOW - 600, ['files' => ['informe.pdf']]),
            6 => $this->mail(6, 'bob@example.com', 'Estoy de vacaciones.', self::NOW - 300, ['auto' => true]),
        ];

        // A mailbox that does not open keeps nothing.
        $this->fail = 'AUTHENTICATIONFAILED';
        $this->assertSame('AUTHENTICATIONFAILED', inbox::set(
            self::C,
            'imap.example.org:993',
            'cocina@example.org',
            'abcd efgh',
            self::NOW,
            self::NOW
        ));
        $this->assertSame([], inbox::all());

        // It opens: kept, with the password without spaces, and read at once from its day.
        $this->fail = null;
        $this->assertSame('', inbox::set(
            self::C,
            'imap.example.org:993',
            'cocina@example.org',
            "abcd efgh\n",
            self::NOW,
            self::NOW
        ));
        $this->assertSame('abcdefgh', end($this->logins)[2]);
        $this->assertCount(2, listening_plugin::$mailin);
        [$ana, $bob] = listening_plugin::$mailin;
        $this->assertSame('ana@example.com', $ana['email']);
        $this->assertSame('m5@example.com', $ana['messageid']);
        $this->assertSame("Sí, se queda al comedor.\nGracias.", $ana['text']);
        $this->assertStringContainsString('> ¿Se queda?', $ana['full']);
        $this->assertSame(['welcome', (int)$sent->id, ['informe.pdf'], false], [$ana['ref'], $ana['mailid'], $ana['files'],
            $ana['auto']]);
        $this->assertSame(['', 0, true], [$bob['ref'], $bob['mailid'], $bob['auto']]);
        $state = inbox::all()[self::C];
        $this->assertSame([2, '', $day], [$state['count'], $state['error'], $state['since']]);
        $this->assertStringNotContainsString('abcdefgh', (string)get_config(self::C, 'mailinboxes'));

        // Again: nothing new; then one more.
        $this->assertSame([self::C => 0], inbox::read(self::NOW + 300));
        $this->messages[9] = $this->mail(9, 'eva@example.com', 'Una duda', self::NOW + 400);
        $this->assertSame([self::C => 1], inbox::read(self::NOW + 600));
        // The server numbers them again: what is kept is not kept twice.
        $this->validity = 8;
        $this->messages[10] = $this->mail(10, 'rosa@example.com', 'Otra', self::NOW + 700);
        $this->assertSame([self::C => 1], inbox::read(self::NOW + 900));
        $this->assertCount(4, listening_plugin::$mailin);
        $this->assertSame(
            ['rosa@example.com', 'eva@example.com', 'bob@example.com', 'ana@example.com'],
            array_column(api::mail_answers(self::C), 'email')
        );
        $this->assertCount(2, api::mail_answers(self::C, self::NOW));

        // What goes wrong is kept, and nothing is lost.
        $this->fail = 'timeout';
        $this->assertSame([self::C => 'timeout'], inbox::read(self::NOW + 1200));
        $this->assertSame('timeout', inbox::all()[self::C]['error']);
        $this->fail = null;
        $this->assertSame([self::C => 0], inbox::read(self::NOW + 1500));
        $this->assertSame('', inbox::all()[self::C]['error']);

        // Not read any more; what was read stays.
        inbox::remove(self::C);
        $this->assertSame([], inbox::all());
        $this->assertSame([], inbox::read(self::NOW + 1800));
        $this->assertCount(4, api::mail_answers(self::C));
    }

    /**
     * A mailbox that fails for half an hour is told once to whoever is told of the limits, and once when it is read
     * again; a failure that passes sooner is not told.
     */
    public function test_stopped(): void {
        set_config('capemail', 'jefa@example.org', self::C);
        $sink = $this->redirectEmails();
        $this->assertSame('', inbox::set(self::C, 'imap.example.org:993', 'cocina@example.org', 'abcd', self::NOW, self::NOW));
        $start = self::NOW + 300;

        // It fails, and it passes before the half hour: nobody hears it.
        $this->fail = 'timeout';
        inbox::read($start);
        $this->fail = null;
        inbox::read($start + 600);
        $this->assertCount(0, $sink->get_messages());

        // It fails for half an hour: told once.
        $this->fail = 'AUTHENTICATIONFAILED';
        inbox::read($start + 900);
        inbox::read($start + 900 + inbox::STOPPED - 1);
        $this->assertCount(0, $sink->get_messages());
        inbox::read($start + 900 + inbox::STOPPED);
        inbox::read($start + 900 + inbox::STOPPED + 300);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('jefa@example.org', $messages[0]->to);
        $this->assertStringContainsString('has not been read for half an hour', $messages[0]->subject);
        $body = quoted_printable_decode($messages[0]->body);
        $this->assertStringContainsString('AUTHENTICATIONFAILED', $body);
        $this->assertStringContainsString('cocina@example.org', $body);

        // Read again: told once more, and a new failure starts its own half hour.
        $this->fail = null;
        inbox::read($start + 900 + inbox::STOPPED + 600);
        inbox::read($start + 900 + inbox::STOPPED + 900);
        $messages = $sink->get_messages();
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('is read again', $messages[1]->subject);
        $this->fail = 'timeout';
        inbox::read($start + 900 + inbox::STOPPED + 1200);
        $this->assertCount(2, $sink->get_messages());
    }

    /**
     * The answer without what it quotes, as the common programs write it.
     */
    public function test_fresh(): void {
        $this->assertSame('Vale.', inbox::fresh("Vale.\n\nOn Fri, 4 Dec 2026 at 18:00, School <a@example.net> wrote:\n> Hi"));
        $this->assertSame('Vale.', inbox::fresh("Vale.\n\n-----Original Message-----\nFrom: School"));
        $this->assertSame("Vale.\nUn saludo,\nAna", inbox::fresh("Vale.\nUn saludo,\nAna\n\n________________________________\n"
            . "De: Colegio <a@example.net>\nEnviado: viernes"));
        $this->assertSame("Vale.\nAna", inbox::fresh("Vale.\nAna\nDe: Colegio <a@example.net>\nEnviado: viernes, 4 de diciembre"));
        $this->assertSame("De: mi parte, sí.", inbox::fresh("De: mi parte, sí."));
        $this->assertSame("Vale, gracias.\nAna", inbox::fresh("Vale, gracias.\nAna\n-- \nColegio de ejemplo\nCalle Mayor, 1\n"
            . "https://example.net\n\nOn Fri, 4 Dec 2026 at 18:00, School <a@example.net> wrote:\n> Hi"));
        $this->assertSame("Vale.", inbox::fresh("Vale.\n--\nAna"));
        $this->assertSame("Vale.\n--- tres guiones ---\nAna", inbox::fresh("Vale.\n--- tres guiones ---\nAna"));
    }

    /**
     * The address of a tool and the way, for the tools.
     */
    public function test_sender(): void {
        $this->assertNull(api::mail_sender('mod_forum'));
        $this->assertSame('site', api::mail_way());
        settings::set_sender('mod_forum', 'cocina@example.org', 'Cocina');
        $this->assertSame(['cocina@example.org', 'Cocina'], api::mail_sender('mod_forum'));
    }

    /**
     * What comes back by the relay to the mailbox of a tool is not an answer: each address that failed for good is noted
     * and its tool hears it as a bounce, found by the Message-ID of the mail or, without it, by the address; what was only
     * delayed is left.
     */
    public function test_returned(): void {
        global $DB;
        $sink = $this->redirectEmails();
        set_config('mjfrom', 'avisos@example.net', self::C);
        settings::set_relay('smtp-relay.example.org:587');
        set_config('mailway', 'relay', self::C);
        settings::set_sender(self::C, 'cocina@example.org', 'Cocina');
        $this->assertSame('relay', api::mail('ana@example.com', 'El comedor', '<p>Hola</p>', '', [], ['component' => self::C,
            'ref' => 'welcome']));
        $this->assertSame('relay', api::mail('luis@example.com', 'El comedor', '<p>Hola</p>', '', [], ['component' => self::C,
            'ref' => 'menu']));
        $header = $sink->get_messages()[0]->header;
        $sink->close();
        $this->assertSame(1, preg_match('/^Message-ID: (<mrd-\d+\.[a-z0-9]+\.[a-f0-9]{6}@example\.org>)/m', $header, $match));
        $ana = $DB->get_record(mailer::TABLE, ['email' => 'ana@example.com']);
        $DB->set_field(mailer::TABLE, 'timesent', self::NOW - HOURSECS, ['component' => self::C]);

        $daemon = ['email' => 'mailer-daemon@googlemail.com', 'name' => 'Mail Delivery Subsystem', 'auto' => true,
            'subject' => 'Delivery Status Notification (Failure)'];
        $report = fn(string $email, string $action, string $status) => "Reporting-MTA: dns; googlemail.com\r\n"
            . "Arrival-Date: Sat, 05 Dec 2026 05:00:00 -0800\r\n\r\nFinal-Recipient: rfc822; " . $email . "\r\n"
            . "Action: " . $action . "\r\nStatus: " . $status . "\r\nRemote-MTA: dns; mx.example.com\r\n"
            . "Diagnostic-Code: smtp; 550-5.1.1 The email account that you tried to reach does\r\n"
            . " not exist.\r\n";
        $this->messages = [
            4 => $this->mail(4, '', 'No se ha podido entregar.', self::NOW - 600, $daemon + [
                'report' => $report('ana@example.com', 'failed', '5.1.1'),
                'returned' => "From: Cocina <cocina@example.org>\r\nMessage-ID:\r\n " . $match[1] . "\r\nSubject: El comedor\r\n"]),
            5 => $this->mail(5, '', 'Retrasado.', self::NOW - 500, $daemon + [
                'report' => $report('luis@example.com', 'delayed', '4.4.1'), 'returned' => '']),
            6 => $this->mail(6, '', 'No se ha podido entregar.', self::NOW - 400, $daemon + [
                'report' => $report('luis@example.com', 'failed', '5.2.1'), 'returned' => '']),
            7 => $this->mail(7, 'eva@example.com', 'Gracias.', self::NOW - 300),
        ];
        $this->assertSame('', inbox::set(self::C, 'imap.example.org:993', 'cocina@example.org', 'abcd', self::NOW, self::NOW));

        // Only the answer is kept and told.
        $this->assertCount(1, listening_plugin::$mailin);
        $this->assertSame('eva@example.com', listening_plugin::$mailin[0]['email']);
        $this->assertSame(1, $DB->count_records(inbox::TABLE));
        // Two bounces, each with its mail.
        $this->assertCount(2, listening_plugin::$mail);
        [$first, $second] = listening_plugin::$mail;
        $this->assertSame(['ana@example.com', 'bounce', 'welcome'], [$first[0], $first[1], $first[3]]);
        $this->assertSame('5.1.1 550-5.1.1 The email account that you tried to reach does not exist.', $first[2]);
        $this->assertSame(['luis@example.com', 'bounce', 'menu'], [$second[0], $second[1], $second[3]]);
        $this->assertSame('bounce', events::state('ana@example.com')['event']);
        $this->assertSame('failed', $DB->get_field(mailer::TABLE, 'status', ['id' => $ana->id]));
        $this->assertStringStartsWith('bounce: 5.1.1', $DB->get_field(mailer::TABLE, 'error', ['id' => $ana->id]));
        // Nothing more goes to them.
        $this->assertSame('bad', api::mail('ana@example.com', 'El comedor', '<p>Hola</p>', '', [], ['component' => self::C]));

        // A mailbox that was full: that mail failed, the tool hears it as such, and the address still receives.
        events::forget('luis@example.com');
        $sink = $this->redirectEmails();
        $this->assertSame('relay', api::mail('luis@example.com', 'El comedor', '<p>Hola</p>', '', [], ['component' => self::C,
            'ref' => 'menu']));
        $sink->close();
        $DB->set_field_select(mailer::TABLE, 'timesent', self::NOW - 250, 'timesent > ?', [self::NOW - HOURSECS]);
        $this->messages[8] = $this->mail(8, '', 'Buzón lleno.', self::NOW - 200, $daemon + [
            'report' => $report('luis@example.com', 'failed', '5.2.2'), 'returned' => '']);
        inbox::read(self::NOW);
        $this->assertSame(['luis@example.com', 'failed', 'menu'], [end(listening_plugin::$mail)[0],
            end(listening_plugin::$mail)[1], end(listening_plugin::$mail)[3]]);
        $this->assertNull(events::state('luis@example.com'));
    }

    /**
     * The addresses a report says failed for good; what was delayed or failed for a while is not one.
     */
    public function test_failures(): void {
        $report = "Reporting-MTA: dns; example.net\n\nOriginal-Recipient: rfc822;Ana@Example.com\nFinal-Recipient: rfc822;"
            . " ana@example.com\nAction: failed\nStatus: 5.1.1 (bad mailbox)\nDiagnostic-Code: smtp; 550 No such user\n\n"
            . "Final-Recipient: rfc822; bob@example.com\nAction: delayed\nStatus: 4.4.7\n\n"
            . "Final-Recipient: rfc822; eva@example.com\nAction: failed\nStatus: 4.2.2\n";
        $this->assertSame(
            [['email' => 'ana@example.com', 'status' => '5.1.1', 'said' => '550 No such user']],
            events::failures($report)
        );
        $this->assertSame([], events::failures('Esto no es un informe.'));
        // A mailbox full, or a mail too big, is not a bad address; a mailbox that does not exist, or a domain, is.
        $this->assertFalse(events::address_bad('5.2.2'));
        $this->assertFalse(events::address_bad('5.3.4'));
        $this->assertTrue(events::address_bad('5.1.1'));
        $this->assertTrue(events::address_bad('5.2.1'));
        $this->assertTrue(events::address_bad('5.4.4'));
    }

    /**
     * The mailbox of what comes back of the mails of the organization, shared with other programs: read in its folders,
     * with the password of the mail of the site (never kept), each report once; only those of mails of this site, by
     * their Message-ID; nothing kept as an answer.
     */
    public function test_returns_shared(): void {
        global $CFG, $DB;
        $sink = $this->redirectEmails();
        set_config('mjfrom', 'avisos@example.net', self::C);
        settings::set_relay('smtp-relay.example.org:587');
        set_config('mailway', 'relay', self::C);
        $this->assertSame('avisos@example.net', settings::relay_bounce(self::C));
        $this->assertSame('relay', api::mail('ana@example.com', 'Aviso', '<p>Hola</p>', '', [], ['component' => self::C,
            'ref' => 'aviso']));
        $header = $sink->get_messages()[0]->header;
        $sink->close();
        $this->assertSame(1, preg_match('/^Message-ID: (<mrd-(\d+)\.[a-z0-9]+\.[a-f0-9]{6}@example\.net>)/m', $header, $match));
        $DB->set_field(mailer::TABLE, 'timesent', self::NOW - HOURSECS, ['component' => self::C]);
        $CFG->smtpuser = 'noreply@example.org';
        $CFG->smtppass = 'clave-de-la-app';

        $daemon = ['email' => 'mailer-daemon@googlemail.com', 'name' => 'Mail Delivery Subsystem', 'auto' => true,
            'subject' => 'Delivery Status Notification (Failure)'];
        $report = fn(string $email) => "Reporting-MTA: dns; googlemail.com\n\nFinal-Recipient: rfc822; " . $email
            . "\nAction: failed\nStatus: 5.1.1\nDiagnostic-Code: smtp; 550 5.1.1 No such user\n";
        $this->messages = [
            2 => $this->mail(2, '', 'No entregado.', self::NOW - 600, $daemon + ['report' => $report('ana@example.com'),
                'returned' => 'Message-ID: ' . $match[1] . "\n"]),
            3 => $this->mail(3, '', 'No entregado.', self::NOW - 500, $daemon + ['report' => $report('luis@example.com'),
                'returned' => "Message-ID: <eguahe-1.abc@example.net>\n"]),
            4 => $this->mail(4, '', 'No entregado.', self::NOW - 400, $daemon + ['report' => $report('ana@example.com'),
                'returned' => 'Message-ID: <mrd-' . $match[2] . ".abc.000000@example.net>\n"]),
            5 => $this->mail(5, '', 'No entregado.', self::NOW - 350, $daemon + ['report' => $report('rosa@example.invalid'),
                'returned' => '']),
            6 => $this->mail(6, 'eva@example.com', 'Gracias.', self::NOW - 300),
        ];
        $folders = ['INBOX', '[Gmail]/Papelera', '[Gmail]/Spam'];

        // A folder the mailbox does not have: nothing is kept.
        $this->missing = ['[Gmail]/Spam'];
        $this->assertSame('folder [Gmail]/Spam', inbox::set(
            self::C,
            'imap.example.org:993',
            'noreply@example.org',
            '',
            self::NOW,
            self::NOW,
            $folders,
            true,
            true
        ));
        $this->assertSame([], inbox::all());
        $this->missing = [];
        $this->folders = [];
        $this->assertSame('', inbox::set(
            self::C,
            'imap.example.org:993',
            'noreply@example.org',
            '',
            self::NOW,
            self::NOW,
            $folders,
            true,
            true
        ));
        $this->assertSame('clave-de-la-app', end($this->logins)[2]);
        $this->assertStringNotContainsString('clave-de-la-app', (string)get_config(self::C, 'mailinboxes'));
        $state = inbox::all()[self::C];
        $this->assertSame([$folders, true, true], [$state['folders'], $state['sitepass'], $state['returns']]);
        // Each folder opened when it was set and when it was read; the same mails in the three, taken once.
        $this->assertSame(array_merge($folders, $folders), $this->folders);
        $this->assertCount(1, listening_plugin::$mail);
        $this->assertSame(['ana@example.com', 'bounce', 'aviso'], [listening_plugin::$mail[0][0], listening_plugin::$mail[0][1],
            listening_plugin::$mail[0][3]]);
        $this->assertNull(events::state('luis@example.com'));
        $this->assertNull(events::state('rosa@example.invalid'));
        $this->assertSame(0, $DB->count_records(inbox::TABLE));
        $this->assertCount(0, listening_plugin::$mailin);
        // Read again: where each folder stopped, nothing twice.
        inbox::read(self::NOW + 300);
        $this->assertCount(1, listening_plugin::$mail);
    }

    /**
     * The attachments of an answer are kept with it, up to the most of an answer, for its tool only, and forgotten when
     * the copies of the mails sent are; the answer keeps their names.
     */
    public function test_attachments(): void {
        $pdf = '%PDF-1.4 justificante';
        $this->messages = [
            5 => $this->mail(5, 'eva@example.com', 'Les mando el justificante.', self::NOW - 400, [
                'files' => ['justificante.pdf', 'enorme.zip'],
                'attachments' => [
                    ['name' => 'justificante.pdf', 'mime' => 'application/pdf', 'size' => strlen($pdf), 'data' => $pdf],
                    ['name' => 'enorme.zip', 'mime' => 'application/zip', 'size' => inbox::FILESMOST + 1, 'data' => 'x'],
                ]]),
        ];
        $this->assertSame('', inbox::set(self::C, 'imap.example.org:993', 'cocina@example.org', 'abcd', self::NOW, self::NOW));
        $answer = listening_plugin::$mailin[0];
        $this->assertSame(['justificante.pdf', 'enorme.zip'], $answer['files']);
        $files = api::mail_answer_files(self::C, $answer['id']);
        $this->assertCount(1, $files);
        $this->assertSame(
            ['justificante.pdf', 'application/pdf', strlen($pdf), $pdf],
            [$files[0]['name'], $files[0]['mime'], $files[0]['size'], $files[0]['data']]
        );
        $this->assertSame([], api::mail_answer_files('local_oksigeniameals', $answer['id']));
        // Ready to pass on.
        $sink = $this->redirectEmails();
        $this->assertNotSame('invalid', api::mail('secretaria@example.org', 'Justificante', '<p>Va adjunto.</p>', '', [], [
            'component' => self::C, 'files' => $files]));
        $sink->close();
        inbox::forget_files(time() + inbox::FILESKEEP + DAYSECS);
        $this->assertSame([], api::mail_answer_files(self::C, $answer['id']));
    }

    /**
     * The notices of the provider of the mailbox (Google's alerts when it is set up or shared) and any other machine that
     * nobody may answer are not answers: neither kept nor told.
     */
    public function test_noreply(): void {
        global $DB;
        $this->messages = [
            3 => $this->mail(3, 'no-reply@accounts.google.com', 'Alerta de seguridad', self::NOW - 600, ['name' => 'Google']),
            4 => $this->mail(4, 'mail-noreply@google.com', 'Consejos para tu bandeja', self::NOW - 500),
            5 => $this->mail(5, 'eva@example.com', 'Se queda al comedor.', self::NOW - 400),
        ];
        $this->assertSame('', inbox::set(self::C, 'imap.example.org:993', 'cocina@example.org', 'abcd', self::NOW, self::NOW));
        $this->assertSame(1, $DB->count_records(inbox::TABLE));
        $this->assertCount(1, listening_plugin::$mailin);
        $this->assertSame('eva@example.com', listening_plugin::$mailin[0]['email']);
        $machines = ['no-reply@accounts.google.com', 'mail-noreply@google.com', 'noreply@example.org', 'do-not-reply@example.net',
            'DoNotReply@example.net', 'mailer-daemon@googlemail.com', 'postmaster@example.org'];
        foreach ($machines as $machine) {
            $this->assertTrue(inbox::noreply($machine), $machine);
        }
        foreach (['eva@example.com', 'reply@example.com', 'noemi@example.com', 'norberto.reply@example.com'] as $person) {
            $this->assertFalse(inbox::noreply($person), $person);
        }
    }

    /**
     * A person who reads the mailbox too may archive or delete before the pass: the folders change alone, with the
     * password kept; the new ones (all the mail, the bin) bring nothing twice, neither an answer nor a mail that came
     * back; and what the mailbox sent itself is not even fetched.
     */
    public function test_folders(): void {
        global $DB;
        $sink = $this->redirectEmails();
        set_config('mjfrom', 'avisos@example.net', self::C);
        settings::set_relay('smtp-relay.example.org:587');
        set_config('mailway', 'relay', self::C);
        settings::set_sender(self::C, 'cocina@example.org', 'Cocina');
        $this->assertSame('relay', api::mail('ana@example.com', 'El comedor', '<p>Hola</p>', '', [], ['component' => self::C,
            'ref' => 'welcome']));
        $header = $sink->get_messages()[0]->header;
        $sink->close();
        $this->assertSame(1, preg_match('/^Message-ID: (<mrd-\d+\.[a-z0-9]+\.[a-f0-9]{6}@example\.org>)/m', $header, $match));
        $DB->set_field(mailer::TABLE, 'timesent', self::NOW - HOURSECS, ['component' => self::C]);
        $daemon = ['email' => 'mailer-daemon@googlemail.com', 'name' => 'Mail Delivery Subsystem', 'auto' => true,
            'subject' => 'Delivery Status Notification (Failure)'];
        $this->messages = [
            4 => $this->mail(4, '', 'No se ha podido entregar.', self::NOW - 600, $daemon + [
                'report' => "Reporting-MTA: dns; googlemail.com\n\nFinal-Recipient: rfc822; ana@example.com\n"
                    . "Action: failed\nStatus: 5.1.1\nDiagnostic-Code: smtp; 550 5.1.1 No such user\n",
                'returned' => 'Message-ID: ' . $match[1] . "\n"]),
            5 => $this->mail(5, 'eva@example.com', 'Gracias.', self::NOW - 500),
            // A letter the mailbox sent, as Gmail keeps it in its sent mail and in all the mail.
            6 => $this->mail(6, 'Cocina@Example.org', 'El menú de la semana.', self::NOW - 400),
        ];
        $this->assertSame('', inbox::set(self::C, 'imap.example.org:993', 'cocina@example.org', 'abcd', self::NOW, self::NOW));
        $this->assertCount(1, listening_plugin::$mail);
        $this->assertCount(1, listening_plugin::$mailin);
        $this->assertNotContains(6, $this->fetched);

        // Other folders, with the same password: the new ones are read from the day of the mailbox, nothing twice.
        $logins = count($this->logins);
        $this->assertSame('', inbox::set_folders(self::C, ['INBOX', '[Gmail]/Todos', '[Gmail]/Papelera'], self::NOW + 60));
        $this->assertSame(['INBOX', '[Gmail]/Todos', '[Gmail]/Papelera'], inbox::all()[self::C]['folders']);
        $this->assertSame(['imap.example.org:993', 'cocina@example.org', 'abcd'], $this->logins[$logins]);
        $this->assertContains('[Gmail]/Todos', $this->folders);
        $this->assertCount(1, listening_plugin::$mail);
        $this->assertCount(1, listening_plugin::$mailin);
        $this->assertSame(1, $DB->count_records(inbox::TABLE));
        $this->assertNotContains(6, $this->fetched);
        $this->assertSame('', inbox::all()[self::C]['error']);

        // A folder that is not there: the folders stay as they were; and a tool without a mailbox has none to change.
        $this->missing = ['[Gmail]/Bin'];
        $this->assertSame('folder [Gmail]/Bin', inbox::set_folders(self::C, ['INBOX', '[Gmail]/Bin'], self::NOW + 120));
        $this->assertSame(['INBOX', '[Gmail]/Todos', '[Gmail]/Papelera'], inbox::all()[self::C]['folders']);
        $this->assertSame('missing', inbox::set_folders('local_nothing', ['INBOX'], self::NOW + 120));
    }
}
