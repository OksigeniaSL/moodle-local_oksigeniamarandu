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
 * Tests of the mails of the tools: the way of each one (home by the mail of the site, the rest by Mailjet when the site
 * chose it), what goes when Mailjet fails or stops, the line of a send to many, the quota of the month, the events of
 * Mailjet, the notices of Moodle marked for this way, and what the page asks Mailjet. Mailjet is never called: a fake
 * keeps what would be sent. Addresses are made up.
 *
 * @package    local_oksigeniamarandu
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\mail\mailer
 * @covers     \local_oksigeniamarandu\local\mail\quota
 * @covers     \local_oksigeniamarandu\local\mail\events
 * @covers     \local_oksigeniamarandu\local\mail\hook
 * @covers     \local_oksigeniamarandu\local\mail\check
 * @covers     \local_oksigeniamarandu\local\mail\settings
 * @covers     \local_oksigeniamarandu\local\mail\page
 */
#[\PHPUnit\Framework\Attributes\CoversClass(mailer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(quota::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(events::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(hook::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(check::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(settings::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(page::class)]
final class mail_test extends \advanced_testcase {
    /** The plugin. */
    private const C = 'local_oksigeniamarandu';

    /** A Wednesday of November at 11:00, in Madrid. */
    private const NOW = 1795428000;

    /** @var array The calls to Mailjet: method, path and body. */
    private array $calls = [];

    /** @var callable|null What Mailjet answers instead of the usual, when it returns something. */
    private $answer = null;

    /** @var int The last id Mailjet gave a mail. */
    private int $next = 1000;

    /**
     * A site whose home is example.org, and a Mailjet that takes everything.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid');
        $CFG->noreplyaddress = 'noreply@example.org';
        set_config('capemail', 'admin@example.org', self::C);
        require_once(__DIR__ . '/../fixtures/listening_plugin.php');
        require_once(__DIR__ . '/../fixtures/listening_plugin_lib.php');
        listening_plugin::forget();
        mailer::fake_relay_for_tests(null);
        mailjet_api::fake_for_tests(function (string $method, string $path, ?array $body): array {
            $this->calls[] = [$method, $path, $body];
            $out = $this->answer ? ($this->answer)($method, $path, $body) : null;
            if ($out !== null) {
                return $out;
            }
            if ($path === '/v3.1/send') {
                return [201, ['Messages' => array_map(function (array $message): array {
                    $this->next++;
                    return ['Status' => 'success', 'CustomID' => $message['CustomID'],
                        'To' => [['Email' => $message['To'][0]['Email'], 'MessageID' => $this->next]]];
                }, $body['Messages'])]];
            }
            if (strpos($path, '/v3/REST/sender') === 0) {
                return [200, ['Data' => [['Email' => 'avisos@example.net', 'Status' => 'Active']]]];
            }
            if (strpos($path, '/v3/REST/dns/') === 0) {
                return [200, ['Data' => [['DKIMStatus' => 'OK', 'SPFStatus' => 'Error']]]];
            }
            if (strpos($path, '/v3/REST/statcounters') === 0) {
                return [200, ['Data' => [['MessageSentCount' => 50], ['MessageSentCount' => 30]]]];
            }
            return [200, ['Data' => []]];
        });
    }

    /**
     * Mailjet answers again as it does.
     */
    protected function tearDown(): void {
        mailjet_api::fake_for_tests(null);
        mailer::fake_relay_for_tests(null);
        parent::tearDown();
    }

    /**
     * The site chooses Mailjet, with its keys and its sender.
     */
    private function choose_mailjet(): void {
        settings::set_keys('the-key', 'the-secret');
        set_config('mjfrom', 'avisos@example.net', self::C);
        set_config('mjreplyto', 'secretaria@example.org', self::C);
        set_config('mailway', 'mailjet', self::C);
    }

    /**
     * The sends Mailjet got.
     *
     * @return array[] Their bodies.
     */
    private function sends(): array {
        return array_values(array_map(fn($call) => $call[2], array_filter($this->calls, fn($call) => $call[1] === '/v3.1/send')));
    }

    /**
     * A mail as the plugins pass it.
     *
     * @param string $email
     * @param array $more
     * @return array
     */
    private function letter(string $email, array $more = []): array {
        return $more + ['email' => $email, 'subject' => 'La salida del jueves', 'component' => self::C, 'ref' => 'r1',
            'html' => '<p>Salimos a las <b>9:00</b>.</p><img src="cid:logo" alt="Colegio">',
            'images' => [['cid' => 'logo', 'name' => 'logo.png', 'mime' => 'image/png', 'data' => 'PNGDATA']]];
    }

    /**
     * Home by the mail of the site; the rest by the mail of the site too, until the site chooses Mailjet; then, by
     * Mailjet, with the pictures inside, no tracking and the answers to the organization.
     */
    public function test_way(): void {
        global $DB;
        $sink = $this->redirectEmails();
        $this->assertSame('site', mailer::send($this->letter('ana@example.com'), self::NOW));
        $this->assertSame('site', mailer::send($this->letter('pepe@sub.example.org'), self::NOW));
        $this->assertCount(2, $sink->get_messages());
        $this->assertSame([], $this->calls);

        $this->choose_mailjet();
        $this->assertSame('site', mailer::send($this->letter('pepe@example.org'), self::NOW));
        $mail = $sink->get_messages()[2];
        $this->assertStringContainsString('Content-ID: <logo>', $mail->body);
        $this->assertStringContainsString('Auto-Submitted: auto-generated', $mail->header);
        $this->assertStringContainsString('secretaria@example.org', $mail->header);
        $this->assertSame([], $this->calls);

        $this->assertSame('mailjet', mailer::send($this->letter('ana@example.com'), self::NOW));
        $this->assertCount(3, $sink->get_messages());
        $message = $this->sends()[0]['Messages'][0];
        $row = $DB->get_record(mailer::TABLE, ['email' => 'ana@example.com', 'way' => 'mailjet'], '*', MUST_EXIST);
        $this->assertSame(['avisos@example.net', 'disabled', 'disabled', 'mrd-' . $row->id, 'logo', 'secretaria@example.org'], [
            $message['From']['Email'], $message['TrackOpens'], $message['TrackClicks'], $message['CustomID'],
            $message['InlinedAttachments'][0]['ContentID'], $message['ReplyTo']['Email']]);
        $this->assertStringContainsString('9:00', $message['TextPart']);
        $this->assertSame(['sent', '1001', null], [$row->status, $row->mjid, $row->payload]);
        // Without a way out of its own: ours, the page with one click and a mail to the address that answers, so that
        // Mailjet does not put its own (it keeps only one with an https and its one click).
        $page = optout::url('ana@example.com', self::C)->out(false);
        $this->assertSame(
            '<' . $page . '>, <mailto:secretaria@example.org?subject='
                . rawurlencode(get_string('mail:letter:unsubsubject', self::C)) . '>',
            $message['Headers']['List-Unsubscribe']
        );
        $this->assertSame('List-Unsubscribe=One-Click', $message['Headers']['List-Unsubscribe-Post']);
        // By the mail of the site, none.
        $this->assertStringNotContainsString('List-Unsubscribe', $mail->header);

        // An address that is not one.
        $this->assertSame('invalid', api::mail('no-es-correo', 'Hola', '<p>Hola</p>'));
        $user = $this->getDataGenerator()->create_user(['email' => 'luis@example.com', 'suspended' => 1]);
        $this->assertSame('invalid', api::mail($user->id, 'Hola', '<p>Hola</p>'));
    }

    /**
     * Mailjet fails for a while: one person, at once by the mail of the site. Mailjet refuses the keys: it stays aside,
     * whoever is told of the limits hears it once, a send to many waits, and it comes back when Mailjet takes mails again.
     */
    public function test_mailjet_fails(): void {
        global $DB;
        $sink = $this->redirectEmails();
        $this->choose_mailjet();
        $this->answer = fn($method, $path) => $path === '/v3.1/send' ? [503, ['ErrorMessage' => 'Busy']] : null;
        $this->assertSame('site', mailer::send($this->letter('ana@example.com'), self::NOW));
        $this->assertCount(1, $sink->get_messages());
        $this->assertStringStartsWith('mailjet: ', $DB->get_field(mailer::TABLE, 'error', ['email' => 'ana@example.com']));
        $this->assertNull(mailer::paused(self::NOW));

        $this->answer = fn($method, $path) => $path === '/v3.1/send' ? [401, ['ErrorMessage' => 'Unauthorized']] : null;
        $this->assertSame('site', mailer::send($this->letter('eva@example.com'), self::NOW));
        $this->assertNotNull(mailer::paused(self::NOW));
        $subjects = array_map(fn($mail) => $mail->subject, $sink->get_messages());
        $this->assertContains(get_string('mail:paused:subject', self::C, (object)['site' => settings::from()[1]]), $subjects);
        $count = count($sink->get_messages());
        $calls = count($this->sends());

        // Aside: one person by the mail of the site without asking Mailjet; a send to many waits; once.
        $this->assertSame('site', mailer::send($this->letter('rosa@example.com'), self::NOW + 60));
        $this->assertSame('queued', mailer::send($this->letter('juan@example.com', ['bulk' => true]), self::NOW + 60));
        $this->assertSame($calls, count($this->sends()));
        $this->assertCount($count + 1, $sink->get_messages());
        // It is looked at again once the pause is over.
        $this->assertSame('paused', $DB->get_field(mailer::TABLE, 'waiting', ['email' => 'juan@example.com']));
        $this->assertSame(
            ['site' => 0, 'mailjet' => 0, 'relay' => 0, 'waiting' => 0, 'failed' => 0],
            mailer::process(self::NOW + 120)
        );

        // Mailjet takes mails again.
        $this->answer = null;
        $later = self::NOW + mailer::PAUSE + 300;
        $this->assertSame(['site' => 0, 'mailjet' => 1, 'relay' => 0, 'waiting' => 0, 'failed' => 0], mailer::process($later));
        $this->assertNull(mailer::paused($later));
        $this->assertSame('', (string)get_config(self::C, 'mailpaused'));
    }

    /**
     * A send to many waits in the line, with its pictures kept once, and goes in one call; what fails for a while is
     * tried again, and after a day it gives up and the plugin hears it.
     */
    public function test_line(): void {
        global $DB;
        $this->redirectEmails();
        $this->choose_mailjet();
        foreach (['a@example.com', 'b@example.com', 'c@example.com'] as $email) {
            $this->assertSame('queued', api::mail($email, 'Menú', '<p>Menú</p><img src="cid:logo" alt="">', '', [
                ['cid' => 'logo', 'name' => 'logo.png', 'mime' => 'image/png', 'data' => 'PNGDATA'],
            ], ['component' => self::C, 'bulk' => true, 'unsubscribe' => 'https://example.org/baja?k=1', 'ref' => 'menu']));
        }
        $this->assertCount(1, get_file_storage()->get_area_files(
            \context_system::instance()->id,
            self::C,
            mailer::FILEAREA,
            0,
            'id',
            false
        ));
        $this->assertSame([], $this->calls);
        $this->assertSame(['site' => 0, 'mailjet' => 3, 'relay' => 0, 'waiting' => 0, 'failed' => 0], mailer::process(self::NOW));
        $sends = $this->sends();
        $this->assertCount(1, $sends);
        $this->assertCount(3, $sends[0]['Messages']);
        $message = $sends[0]['Messages'][0];
        $this->assertSame(base64_encode('PNGDATA'), $message['InlinedAttachments'][0]['Base64Content']);
        $this->assertSame('<https://example.org/baja?k=1>', $message['Headers']['List-Unsubscribe']);
        $this->assertSame('List-Unsubscribe=One-Click', $message['Headers']['List-Unsubscribe-Post']);
        // Nothing waits: the pictures go, an hour after they were kept.
        mailer::process(time() + HOURSECS + 60);
        $this->assertCount(0, get_file_storage()->get_area_files(
            \context_system::instance()->id,
            self::C,
            mailer::FILEAREA,
            0,
            'id',
            false
        ));

        // A while of errors: tried again, then given up.
        $this->answer = fn($method, $path) => $path === '/v3.1/send' ? [500, ['ErrorMessage' => 'Down']] : null;
        api::mail('d@example.com', 'Menú', '<p>Menú</p>', '', [], ['component' => self::C, 'bulk' => true, 'ref' => 'menu']);
        $start = self::NOW + 2 * HOURSECS;
        $id = (int)$DB->get_field(mailer::TABLE, 'id', ['email' => 'd@example.com']);
        $DB->set_field(mailer::TABLE, 'timequeued', $start, ['id' => $id]);
        $this->assertSame(1, mailer::process($start)['waiting']);
        $row = $DB->get_record(mailer::TABLE, ['id' => $id]);
        $this->assertSame(['retry', 1, $start + MINSECS], [$row->waiting, (int)$row->attempts, (int)$row->timeretry]);
        // One of a send to many waits three days, not one.
        $this->assertSame(1, mailer::process($start + mailer::GIVEUP)['waiting']);
        $this->assertSame(1, mailer::process($start + mailer::GIVEUPBULK)['failed']);
        $this->assertSame('failed', $DB->get_field(mailer::TABLE, 'status', ['id' => $id]));
        $this->assertSame([['d@example.com', 'failed', 'http 500 Down', 'menu']], array_map(
            fn($one) => array_slice($one, 0, 4),
            listening_plugin::$mail
        ));
    }

    /**
     * The quota of the month: what Mailjet counts for the whole account, the warnings once each, what is routine by the
     * mail of the site past its share, a send to many waiting at the quota until a person lets it go.
     */
    public function test_quota(): void {
        global $DB;
        $sink = $this->redirectEmails();
        $this->choose_mailjet();
        set_config('mailquota', 100, self::C);
        $this->assertSame(80, quota::refresh(self::NOW));
        $this->assertSame(80, quota::used(self::NOW));
        $this->assertSame(['used' => 80, 'quota' => 100, 'share' => 80, 'routine' => 80], array_slice(quota::state(self::NOW), 0, 4));
        $this->assertSame('near', quota::warn(self::NOW));
        $this->assertNull(quota::warn(self::NOW + 60));
        $this->assertCount(1, $sink->get_messages());

        // Routine, by the mail of the site; the rest, by Mailjet.
        $this->assertSame('site', mailer::send($this->letter('ana@example.com', ['routine' => true]), self::NOW));
        $this->assertSame('mailjet', mailer::send($this->letter('eva@example.com'), self::NOW));

        // At the quota: a send to many waits, one person goes on.
        set_config('mailmonth', json_encode(['month' => '2026-11', 'sent' => 100, 'time' => self::NOW]), self::C);
        $this->assertSame('full', quota::warn(self::NOW));
        $this->assertSame('queued', mailer::send($this->letter('juan@example.com', ['bulk' => true]), self::NOW));
        $this->assertSame('quota', $DB->get_field(mailer::TABLE, 'waiting', ['email' => 'juan@example.com']));
        $this->assertSame(0, mailer::process(self::NOW + HOURSECS)['mailjet']);
        $this->assertSame('mailjet', mailer::send($this->letter('rosa@example.com'), self::NOW));
        $this->assertSame(1, mailer::release());
        $this->assertSame(1, mailer::process(self::NOW)['mailjet']);

        // Next month, nothing counted yet.
        $this->assertSame(0, quota::used(self::NOW + 31 * DAYSECS));
    }

    /**
     * What Mailjet tells: a bounce for good, a block and a mark of spam are noted, the plugin hears of its own mail,
     * every plugin of one Marandu did not send; a bounce that may pass and a repeat in a send are left; the address
     * receives again when a person says so.
     */
    public function test_events(): void {
        global $DB;
        $this->redirectEmails();
        $this->choose_mailjet();
        mailer::send($this->letter('ana@example.com'), self::NOW);
        $id = (int)$DB->get_field(mailer::TABLE, 'id', ['email' => 'ana@example.com']);
        $taken = events::take([
            ['event' => 'bounce', 'email' => 'Ana@Example.com', 'hard_bounce' => true, 'error' => 'user unknown',
                'CustomID' => 'mrd-' . $id, 'time' => self::NOW + 10],
            ['event' => 'bounce', 'email' => 'eva@example.com', 'hard_bounce' => false, 'error' => 'mailbox busy'],
            ['event' => 'blocked', 'email' => 'eva@example.com', 'error' => 'duplicate in campaign'],
            ['event' => 'spam', 'email' => 'rosa@example.com', 'source' => 'JMRPP', 'CustomID' => 'eguahe-1'],
            ['event' => 'open', 'email' => 'luis@example.com'],
        ], self::NOW + 20);
        $this->assertSame(2, $taken);
        $this->assertSame('failed', $DB->get_field(mailer::TABLE, 'status', ['id' => $id]));
        $this->assertSame(['ana@example.com', 'bounce', 'user unknown', 'r1', self::NOW + 10], listening_plugin::$mail[0]);
        $this->assertSame(['rosa@example.com', 'spam', 'JMRPP', ''], array_slice(listening_plugin::$mail[1], 0, 4));
        $this->assertSame('bounce', api::mail_state('ana@example.com')['event']);
        $this->assertNull(api::mail_state('eva@example.com'));

        // Nothing more to a bounce; after spam, one person yes, a send to many and routine no.
        $this->assertSame('bad', mailer::send($this->letter('ana@example.com'), self::NOW + 60));
        $this->assertSame('mailjet', mailer::send($this->letter('rosa@example.com'), self::NOW + 60));
        $this->assertSame('bad', mailer::send($this->letter('rosa@example.com', ['bulk' => true]), self::NOW + 60));
        $this->assertSame('bad', mailer::send($this->letter('rosa@example.com', ['routine' => true]), self::NOW + 60));
        // A spam after a bounce does not make it lighter.
        events::take([['event' => 'spam', 'email' => 'ana@example.com']], self::NOW + 70);
        $this->assertSame('bounce', api::mail_state('ana@example.com')['event']);
        $this->assertTrue(events::forget('ana@example.com'));
        $this->assertSame('mailjet', mailer::send($this->letter('ana@example.com'), self::NOW + 80));

        // Refused for who sent it (DMARC, a signature, a policy), not for the address: the mail failed, the address
        // receives, and the tool hears nothing of a bounce.
        mailer::send($this->letter('marta@example.com'), self::NOW + 90);
        $id = (int)$DB->get_field(mailer::TABLE, 'id', ['email' => 'marta@example.com']);
        $heard = count(listening_plugin::$mail);
        $this->assertSame(0, events::take([['event' => 'bounce', 'email' => 'marta@example.com', 'hard_bounce' => true,
            'error_related_to' => 'domain', 'error' => 'policy related',
            'comment' => '550 5.7.26 Unauthenticated email from example.net is not accepted due to its DMARC policy',
            'CustomID' => 'mrd-' . $id]], self::NOW + 100));
        $this->assertNull(api::mail_state('marta@example.com'));
        $this->assertSame('failed', $DB->get_field(mailer::TABLE, 'status', ['id' => $id]));
        $this->assertCount($heard, listening_plugin::$mail);
        $this->assertTrue(events::sender_refused('550 5.7.1 Message rejected by policy'));
        $this->assertFalse(events::sender_refused('550 5.1.1 The email account that you tried to reach does not exist'));
    }

    /**
     * A notice of Moodle marked for this way: out of home, by Mailjet, and Moodle does not send it again; to home, or
     * unmarked, or if Mailjet does not take it, by the mail of Moodle as always.
     */
    public function test_marked_notices(): void {
        global $DB;
        if (!class_exists(\core\hook\email\before_email_to_user::class)) {
            $this->markTestSkipped('The hook before_email_to_user comes with Moodle 5.3.');
        }
        $sink = $this->redirectEmails();
        $this->choose_mailjet();
        $out = $this->getDataGenerator()->create_user(['email' => 'luis@example.com']);
        $home = $this->getDataGenerator()->create_user(['email' => 'marta@example.org']);
        $from = api::mail_from('local_oksigeniamarandu', true);
        $this->assertSame([hook::HEADER . ': local_oksigeniamarandu; routine'], $from->customheaders);
        $this->assertSame(
            ['component' => 'local_oksigeniamarandu', 'routine' => true, 'letter' => ''],
            hook::mark($from->customheaders)
        );

        $this->assertTrue(email_to_user($out, $from, 'Un número nuevo', 'Texto', '<p>Texto</p>'));
        $this->assertCount(0, $sink->get_messages());
        $this->assertCount(1, $this->sends());
        $this->assertSame('Un número nuevo', $this->sends()[0]['Messages'][0]['Subject']);
        $this->assertSame('mailjet', $DB->get_field(mailer::TABLE, 'way', ['email' => 'luis@example.com']));

        $this->assertTrue(email_to_user($home, api::mail_from('local_oksigeniamarandu'), 'Hola', 'Texto', '<p>Texto</p>'));
        $this->assertTrue(email_to_user($out, \core_user::get_noreply_user(), 'Sin marca', 'Texto'));
        $this->assertCount(2, $sink->get_messages());
        $this->assertCount(1, $this->sends());

        $this->answer = fn($method, $path) => $path === '/v3.1/send' ? [500, ['ErrorMessage' => 'Down']] : null;
        $this->assertTrue(email_to_user($out, api::mail_from('local_oksigeniamarandu'), 'Otra vez', 'Texto', '<p>Texto</p>'));
        $this->assertCount(3, $sink->get_messages());
    }

    /**
     * The way out of a mail: by tool and by kind, signed, heard by the tool; a mail that can be done without does not go
     * to an address that left it, now or from the line; what cannot be done without keeps going.
     */
    public function test_optout(): void {
        global $DB;
        $this->redirectEmails();
        $this->choose_mailjet();
        $token = optout::token('Ana@Example.com', self::C, 'invitation');
        $this->assertSame(['email' => 'ana@example.com', 'component' => self::C, 'category' => 'invitation'], optout::read($token));
        $this->assertNull(optout::read($token . 'x'));
        $this->assertNull(optout::read(str_replace('.', 'x.', $token)));
        $this->assertSame('*', optout::read(optout::token('ana@example.com', self::C))['category']);

        // Left the invitations: they do not go; the rest of the tool, and what cannot be done without, do.
        $this->assertTrue(optout::set('ana@example.com', self::C, 'invitation', true, 'oneclick'));
        $this->assertFalse(optout::set('ana@example.com', self::C, 'invitation', true, 'oneclick'));
        $this->assertSame([['ana@example.com', 'invitation', true]], listening_plugin::$optout);
        $this->assertTrue(api::mail_optout_state('ana@example.com', self::C, 'invitation'));
        $this->assertFalse(api::mail_optout_state('ana@example.com', self::C, 'menu'));
        $this->assertSame('optedout', api::mail('ana@example.com', 'Acto', '<p>Acto</p>', '', [], [
            'component' => self::C, 'category' => 'invitation', 'essential' => false, 'ref' => 'act:7']));
        $this->assertSame(['ana@example.com', 'failed', 'optedout', 'act:7'], array_slice(end(listening_plugin::$mail), 0, 4));
        $this->assertSame('mailjet', api::mail('ana@example.com', 'Menú', '<p>Menú</p>', '', [], [
            'component' => self::C, 'category' => 'menu', 'essential' => false]));
        $this->assertSame('mailjet', api::mail('ana@example.com', 'Cita', '<p>Cita</p>', '', [], [
            'component' => self::C, 'category' => 'invitation']));
        $this->assertSame('las invitaciones a actos', optout::category_name(self::C, 'invitation'));

        // Every kind of the tool: also one waiting in the line, when it goes.
        $this->assertSame('queued', api::mail('ana@example.com', 'Boletín', '<p>Boletín</p>', '', [], [
            'component' => self::C, 'category' => 'news', 'essential' => false, 'bulk' => true]));
        api::mail_optout('ana@example.com', self::C);
        $this->assertSame(['site' => 0, 'mailjet' => 0, 'relay' => 0, 'waiting' => 0, 'failed' => 1], mailer::process(self::NOW));
        $this->assertSame('optedout', $DB->get_field(mailer::TABLE, 'error', ['subject' => 'Boletín']));

        // The way out of an essential mail leaves every kind; of one that can be done without, its kind.
        $calls = count($this->sends());
        api::mail('luis@example.com', 'Acto', '<p>Acto</p>', '', [], ['component' => self::C, 'category' => 'invitation',
            'essential' => false, 'lang' => 'en']);
        api::mail('luis@example.com', 'Cita', '<p>Cita</p>', '', [], ['component' => self::C, 'category' => 'invitation']);
        [$one, $two] = array_slice($this->sends(), $calls);
        $this->assertStringContainsString(
            optout::url('luis@example.com', self::C, 'invitation', 'en')->out(false),
            $one['Messages'][0]['Headers']['List-Unsubscribe']
        );
        $this->assertStringContainsString(
            optout::url('luis@example.com', self::C)->out(false),
            $two['Messages'][0]['Headers']['List-Unsubscribe']
        );

        // Back: it comes again, and the tool hears it.
        $this->assertTrue(api::mail_optout('ana@example.com', self::C, 'invitation', false));
        $this->assertSame(['ana@example.com', 'invitation', false], end(listening_plugin::$optout));
        $this->assertTrue(api::mail_optout_state('ana@example.com', self::C, 'invitation'));
        api::mail_optout('ana@example.com', self::C, '', false);
        $this->assertFalse(api::mail_optout_state('ana@example.com', self::C, 'invitation'));
    }

    /**
     * To Microsoft, by the mail of the site when the site says so: the first ones of the day still by Mailjet to warm
     * up the domain, then the site up to its cap, then Mailjet again; the rest, by Mailjet; and by the site too, with the
     * way out of one touch.
     */
    public function test_microsoft(): void {
        $sink = $this->redirectEmails();
        $this->choose_mailjet();
        mailer::forget_lanes();
        $this->assertTrue(settings::is_microsoft('ana@hotmail.es'));
        $this->assertTrue(settings::is_microsoft('ana@outlook.co.uk'));
        $this->assertTrue(settings::is_microsoft('ana@msn.com'));
        $this->assertFalse(settings::is_microsoft('ana@gmail.com'));
        $this->assertFalse(settings::is_microsoft('ana@livemail.example'));
        // Mailjet, as the rest, until the site says otherwise.
        $this->assertSame('mailjet', api::mail('ana@hotmail.com', 'Hola', '<p>Hola</p>'));
        // Two a day to warm up (the one before counts), then one by the site, then Mailjet past the cap.
        set_config('mailmsway', 'site', self::C);
        set_config('mailmswarm', 2, self::C);
        set_config('mailsitecap', 1, self::C);
        mailer::forget_lanes();
        $this->assertSame('mailjet', mailer::route(['email' => 'luis@outlook.com', 'bulk' => false, 'later' => false,
            'routine' => false], time(), 0, $why, false));
        $this->assertSame('mailjet', api::mail('marta@hotmail.com', 'Hola', '<p>Hola</p>'));
        $this->assertSame('site', api::mail('luis@outlook.com', 'Hola', '<p>Hola</p>'));
        $this->assertSame('mailjet', api::mail('eva@live.com', 'Hola', '<p>Hola</p>'));
        $this->assertSame('mailjet', api::mail('rosa@gmail.com', 'Hola', '<p>Hola</p>'));
        $messages = $sink->get_messages();
        $mail = end($messages);
        $this->assertSame('luis@outlook.com', $mail->to);
        $this->assertStringContainsString('baja.php', $mail->header);
        $this->assertStringContainsString('List-Unsubscribe-Post: List-Unsubscribe=One-Click', $mail->header);
        // To home, by the site and without a way out.
        $this->assertSame('site', api::mail('pepe@example.org', 'Hola', '<p>Hola</p>'));
        $messages = $sink->get_messages();
        $this->assertStringNotContainsString('List-Unsubscribe', end($messages)->header);
        mailer::forget_lanes();
    }

    /**
     * By the mail of the site, from the address the site gives (and its answers there), without the headers of Mailjet
     * when the site does not send by Mailjet; and a test with a letter of the organization's own.
     */
    public function test_site_from(): void {
        global $CFG;
        $sink = $this->redirectEmails();
        $CFG->smtphosts = 'smtp.example.net:587';
        set_config('mailsitefrom', 'secretaria@example.org', self::C);
        $this->assertSame('site', api::mail('pepe@example.org', 'Hola', '<p>Hola</p>'));
        $messages = $sink->get_messages();
        $mail = end($messages);
        $this->assertSame('secretaria@example.org', $mail->from);
        $this->assertStringContainsString('Reply-To: secretaria@example.org', $mail->header);
        $this->assertStringNotContainsString('X-Mailjet', $mail->header);
        $CFG->smtphosts = 'in-v3.mailjet.com:587';
        api::mail('pepe@example.org', 'Hola', '<p>Hola</p>');
        $messages = $sink->get_messages();
        $this->assertStringContainsString('X-Mailjet-TrackOpen: 0', end($messages)->header);
        $result = check::test('pepe@example.org', null, true, ['subject' => 'Jornada de puertas abiertas',
            'text' => "El sábado les esperamos.\n\nTraigan sus preguntas.", 'reason' => '']);
        $this->assertSame('site', $result['way']);
        $messages = $sink->get_messages();
        $mail = end($messages);
        $this->assertSame('Jornada de puertas abiertas', $mail->subject);
        $this->assertStringContainsString('Traigan sus preguntas.', quoted_printable_decode($mail->body));
        $this->assertStringNotContainsString('prueba', \core_text::strtolower(quoted_printable_decode($mail->body)));
        // A line break inside a paragraph stays in the HTML.
        check::test('pepe@example.org', null, true, ['subject' => 'Charla', 'text' => "Les esperamos.\n\nUn saludo,\nEl centro",
            'reason' => '']);
        $messages = $sink->get_messages();
        $this->assertStringContainsString('Un saludo,<br>El centro', str_replace(
            ["=\r\n", "=\n"],
            '',
            quoted_printable_decode(end($messages)->body)
        ));
    }

    /**
     * The common look: the brand of the site, the pieces in order, the pictures inside by what they are, the words that
     * are always the same in the language of the reader, and the way out for a send to many.
     */
    public function test_letter(): void {
        global $SITE;
        $picture = imagecreatetruecolor(40, 20);
        ob_start();
        imagepng($picture);
        $bytes = ob_get_clean();
        $pieces = ['heading' => 'El menú de mañana', 'hello' => 'Hola, Ana:', 'blocks' => [
            ['paragraph' => 'Esto es lo que comerá Leo.'],
            ['data' => [['label' => 'Día', 'value' => 'jueves']]],
            ['picture' => ['picturebytes' => $bytes, 'picturealt' => 'La bandeja']],
            ['action' => ['actionurl' => 'https://example.org/menu', 'actiontext' => 'Ver el menú']],
        ], 'signature' => ['signer' => 'Comedor'], 'reason' => 'Te llega porque eliges el menú.',
            'unsub' => ['unsuburl' => 'https://example.org/baja?k=1']];
        $built = api::mail_html($pieces, 'es');
        $this->assertSame('El menú de mañana', $built['subject']);
        $this->assertSame('https://example.org/baja?k=1', $built['unsubscribe']);
        $this->assertCount(1, $built['images']);
        $cid = sha1($bytes) . '@marandu';
        $this->assertSame($cid, $built['images'][0]['cid']);
        $this->assertStringContainsString('cid:' . $cid, $built['html']);
        $this->assertStringContainsString(format_string($SITE->fullname), $built['html']);
        $this->assertStringContainsString('https://example.org/menu', $built['html']);
        $this->assertStringContainsString(
            get_string_manager()->get_string('mail:letter:unsubtext', self::C, null, 'es'),
            $built['html']
        );
        $this->assertStringContainsString('Esto es lo que comerá Leo.', $built['text']);
        $this->assertStringContainsString('https://example.org/menu', $built['text']);
        $this->assertDoesNotMatchRegularExpression('/\n[ \t]*\n[ \t]*\n/', $built['text']);
        $this->assertStringNotContainsString('om-ink2 om-frame', $built['html']);
        // The filler after the hidden line, short: a long run of invisible characters weighs with spam filters.
        $this->assertLessThanOrEqual(4, substr_count($built['html'], '&#8199;&#65279;&#847;'));
        $this->assertSame('', $built['id']);

        // A picture as white as the paper, with its thin edge.
        $built = api::mail_html(['heading' => 'La pizarra', 'blocks' => [
            ['picture' => ['picturebytes' => $bytes, 'picturealt' => 'La pizarra', 'pictureframe' => true]],
        ]], 'es');
        $this->assertStringContainsString('om-ink2 om-frame', $built['html']);
        $this->assertStringContainsString('border:1px solid', $built['html']);

        // A code to type by hand: large in the mail, alone on its line in the text.
        $built = api::mail_html(['heading' => 'Tu código', 'blocks' => [
            ['paragraph' => 'Escríbelo en la página.'], ['code' => '482913'],
        ]], 'es');
        $this->assertStringContainsString('letter-spacing:6px;', $built['html']);
        $this->assertStringContainsString('>482913</td>', $built['html']);
        $this->assertStringContainsString("\n\n482913\n", $built['text']);

        // A name with «&»: escaped once in the mail, as it is in its text.
        set_config('cardorg', 'Colegio Sol & Mar', self::C);
        $built = api::mail_html(['heading' => 'Hola', 'blocks' => [['paragraph' => 'Texto.']]], 'es');
        $this->assertStringContainsString('Colegio Sol &amp; Mar', $built['html']);
        $this->assertStringNotContainsString('&amp;amp;', $built['html']);
        $this->assertStringContainsString('Colegio Sol & Mar', $built['text']);

        // The foot of the organization from its settings: its address after the tool's lines and its page of the
        // protection of the data, each on its line; its name only when the signature does not say it; the unit under the
        // name in the text, without a dot between them.
        $this->assertTrue(settings::set_foot("Calle del Ejemplo 1\nLa Laguna", 'https://example.org/privacidad'));
        $this->assertFalse(settings::set_foot(null, 'http://example.org/privacidad'));
        $built = api::mail_html(['heading' => 'Hola', 'unit' => 'Comedor', 'blocks' => [['paragraph' => 'Texto.']],
            'signature' => ['signer' => 'Comedor', 'signrole' => 'Colegio Sol & Mar'], 'contact' => ['Teléfono: 922 000 000']], 'es');
        $privacy = get_string_manager()->get_string('mail:letter:privacy', self::C, null, 'es');
        $this->assertStringContainsString("Teléfono: 922 000 000\nCalle del Ejemplo 1\nLa Laguna\n" . $privacy . ': '
            . 'https://example.org/privacidad', $built['text']);
        $this->assertStringContainsString('href="https://example.org/privacidad"', $built['html']);
        $this->assertStringContainsString('>' . $privacy . '</a>', $built['html']);
        $this->assertStringStartsWith("Colegio Sol & Mar\nComedor\n", $built['text']);
        $this->assertStringNotContainsString('·', $built['text']);
        $this->assertSame(2, substr_count($built['text'], 'Colegio Sol & Mar'));
        $this->assertStringNotContainsString("--\nColegio Sol & Mar", $built['text']);
        $this->assertSame(['address' => ['Calle del Ejemplo 1', 'La Laguna'], 'privacyurl' => 'https://example.org/privacidad',
            'privacytext' => $privacy], api::mail_foot('es'));
        $this->assertTrue(settings::set_foot('', ''));
        $this->assertSame(['address' => [], 'privacyurl' => '', 'privacytext' => ''], api::mail_foot());

        // Built and sent at once: a send to many, with its way out.
        $this->choose_mailjet();
        $this->assertSame('queued', api::mail_letter('ana@example.com', $pieces, ['component' => self::C]));
        mailer::process(self::NOW);
        $message = $this->sends()[0]['Messages'][0];
        $this->assertSame('<https://example.org/baja?k=1>', $message['Headers']['List-Unsubscribe']);
        $this->assertSame($cid, $message['InlinedAttachments'][0]['ContentID']);
    }

    /**
     * A notice of Moodle with its mail in the common look: the bell keeps what it had, and the mail that goes out is the
     * one kept, with its pictures; to home by the mail of the site through Marandu, out of home by Mailjet; if Mailjet
     * fails, by the mail of the site through Marandu, never twice.
     */
    public function test_notice_letter(): void {
        global $CFG;
        if (!class_exists(\core\hook\email\before_email_to_user::class)) {
            $this->markTestSkipped('The hook before_email_to_user comes with Moodle 5.3.');
        }
        $sink = $this->redirectEmails();
        $this->choose_mailjet();
        $out = $this->getDataGenerator()->create_user(['email' => 'luis@example.com']);
        $home = $this->getDataGenerator()->create_user(['email' => 'marta@example.org']);
        $notice = function (\stdClass $to): \core\message\message {
            $message = new \core\message\message();
            $message->component = self::C;
            $message->name = 'spend';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $to;
            $message->subject = 'Un envío espera';
            $message->fullmessage = 'Un envío a 20 familias espera tu decisión.';
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '<p>Sencillo</p>';
            $message->contexturl = new \moodle_url('/local/oksigeniamarandu/chat.php');
            $message->contexturlname = 'Conversaciones';
            api::mail_notice($message);
            return $message;
        };
        $message = $notice($out);
        $mark = hook::mark($message->userfrom->customheaders);
        $this->assertSame(self::C, $mark['component']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{40}$/', $mark['letter']);
        $this->assertSame('<p>Sencillo</p>', $message->fullmessagehtml);

        $this->assertTrue(email_to_user(
            $out,
            $message->userfrom,
            $message->subject,
            $message->fullmessage,
            $message->fullmessagehtml
        ));
        $sent = $this->sends()[0]['Messages'][0];
        $this->assertStringContainsString('Un envío a 20 familias espera tu decisión.', $sent['HTMLPart']);
        // With the text version kept with it, not one made again from the HTML: the button keeps its address.
        $this->assertStringContainsString(
            'Conversaciones: https://www.example.com/moodle/local/oksigeniamarandu/chat.php',
            $sent['TextPart']
        );
        $this->assertStringNotContainsString('&amp;', $sent['TextPart']);
        $this->assertStringContainsString('Conversaciones', $sent['HTMLPart']);
        $this->assertStringNotContainsString('Sencillo', $sent['HTMLPart']);
        $this->assertCount(0, $sink->get_messages());

        $message = $notice($home);
        $this->assertTrue(email_to_user(
            $home,
            $message->userfrom,
            $message->subject,
            $message->fullmessage,
            $message->fullmessagehtml
        ));
        $this->assertCount(1, $sink->get_messages());
        $this->assertStringContainsString('Un env', $sink->get_messages()[0]->body);
        $this->assertCount(1, $this->sends());

        // The processor of mail of Moodle takes the notice as sent, so that the whole notice counts as sent.
        require_once($CFG->dirroot . '/message/output/email/message_output_email.php');
        $message = $notice($home);
        $eventdata = (object)['userto' => $home, 'userfrom' => $message->userfrom, 'subject' => $message->subject,
            'fullmessage' => $message->fullmessage, 'fullmessagehtml' => $message->fullmessagehtml, 'notification' => 1,
            'attachment' => null, 'replyto' => null];
        $this->assertTrue((new \message_output_email())->send_message($eventdata));
        $this->assertCount(2, $sink->get_messages());

        $this->answer = fn($method, $path) => $path === '/v3.1/send' ? [500, ['ErrorMessage' => 'Down']] : null;
        $message = $notice($out);
        $this->assertTrue(email_to_user(
            $out,
            $message->userfrom,
            $message->subject,
            $message->fullmessage,
            $message->fullmessagehtml
        ));
        $this->assertCount(3, $sink->get_messages());
    }

    /**
     * What the page asks Mailjet: the keys, the sender (or its whole domain) and DKIM make it ready; SPF is said and
     * does not stop it; keys that do not open the account, not ready.
     */
    public function test_check(): void {
        $this->assertFalse(check::ready());
        settings::set_keys('the-key', 'the-secret');
        set_config('mjfrom', 'avisos@example.net', self::C);
        $state = check::run(null, self::NOW);
        $this->assertSame(['ok', 'ok', 'ok', 'bad'], [$state['keys'], $state['sender'], $state['dkim'], $state['spf']]);
        $this->assertTrue(check::ready());

        // The address is not a sender, but the whole domain is.
        $this->answer = function ($method, $path) {
            if (strpos($path, '/v3/REST/sender') === 0) {
                return [200, ['Data' => strpos($path, '%2A%40') !== false
                    ? [['Email' => '*@example.net', 'Status' => 'Active']] : []]];
            }
            return null;
        };
        $this->assertSame('ok', check::run(null, self::NOW)['sender']);

        // Another sender: what was checked is not for it.
        set_config('mjfrom', 'otra@example.net', self::C);
        $this->assertFalse(check::ready());

        $this->answer = fn($method, $path) => [401, ['ErrorMessage' => 'Unauthorized']];
        $this->assertSame('bad', check::run(null, self::NOW)['keys']);
        $this->assertFalse(check::ready());

        // The test goes by Mailjet whatever the way is, and never by the mail of the site.
        $sink = $this->redirectEmails();
        $this->answer = null;
        $this->assertSame(['ok' => true, 'way' => 'mailjet', 'error' => ''], check::test('ana@example.com', self::NOW));
        $this->answer = fn($method, $path) => [500, ['ErrorMessage' => 'Down']];
        $this->assertFalse(check::test('ana@example.com', self::NOW)['ok']);
        $this->assertCount(0, $sink->get_messages());
        $this->assertSame('site', get_config(self::C, 'mailway') ?: 'site');
    }

    /**
     * Attachments, by both ways and in the line; past their weight the mail does not go, and the plugin hears it.
     */
    public function test_files(): void {
        global $DB;
        $sink = $this->redirectEmails();
        $pdf = ['name' => 'Previsión de compras.pdf', 'mime' => 'application/pdf', 'data' => '%PDF-1.4 ejemplo'];

        // Home, by the mail of the site.
        $this->assertSame('site', api::mail(
            'pepe@example.org',
            'Encargo',
            '<p>Adjunto el encargo.</p>',
            '',
            [],
            ['component' => self::C, 'files' => [$pdf]]
        ));
        $mail = $sink->get_messages()[0];
        $this->assertStringContainsString('Content-Disposition: attachment', $mail->body);
        $this->assertStringContainsString('application/pdf', $mail->body);

        // Out of home, by Mailjet; and in the line, also after it waited.
        $this->choose_mailjet();
        $this->assertSame('mailjet', api::mail(
            'catering@example.com',
            'Previsión',
            '<p>Adjunto la previsión.</p>',
            '',
            [],
            ['component' => self::C, 'files' => [$pdf]]
        ));
        $attachment = $this->sends()[0]['Messages'][0]['Attachments'][0];
        $this->assertSame(
            ['application/pdf', 'Previsión de compras.pdf', base64_encode('%PDF-1.4 ejemplo')],
            [$attachment['ContentType'], $attachment['Filename'], $attachment['Base64Content']]
        );
        $this->assertSame('queued', api::mail(
            'tutor@example.com',
            'Lista',
            '<p>La lista.</p>',
            '',
            [],
            ['component' => self::C, 'files' => [$pdf], 'later' => true, 'ref' => 'lista']
        ));
        mailer::process(self::NOW);
        $this->assertSame(base64_encode('%PDF-1.4 ejemplo'), $this->sends()[1]['Messages'][0]['Attachments'][0]['Base64Content']);

        // Too heavy: it does not go.
        $big = ['name' => 'grande.pdf', 'mime' => 'application/pdf', 'data' => str_repeat('x', mailer::MAXFILES + 1)];
        $this->assertSame('toobig', api::mail(
            'catering@example.com',
            'Grande',
            '<p>Grande.</p>',
            '',
            [],
            ['component' => self::C, 'files' => [$big], 'ref' => 'grande']
        ));
        $this->assertDebuggingCalled();
        $this->assertSame(['catering@example.com', 'failed', 'toobig', 'grande'], array_slice(end(listening_plugin::$mail), 0, 4));
        $this->assertCount(2, $this->sends());
        $this->assertSame(0, $DB->count_records(mailer::TABLE, ['email' => 'catering@example.com', 'subject' => 'Grande']));
    }

    /**
     * Every date of the page in the same way: today, yesterday, or its day, always with its hour.
     */
    public function test_when(): void {
        $hour = fn(int $time) => userdate($time, get_string('strftimetime', 'langconfig'));
        $early = self::NOW - 90 * MINSECS;
        $late = self::NOW - 11 * HOURSECS - 50 * MINSECS;
        $before = self::NOW - 3 * DAYSECS;
        $this->assertSame('today at ' . $hour($early), page::when($early, self::NOW));
        $this->assertSame('yesterday at ' . $hour($late), page::when($late, self::NOW));
        $this->assertSame(
            'on ' . userdate($before, get_string('strftimedateshort', 'langconfig')) . ' at ' . $hour($before),
            page::when($before, self::NOW)
        );
        $this->assertSame('Today at ' . $hour(self::NOW), page::when(self::NOW, self::NOW, true));
    }

    /**
     * The domains of home: written in any way, and the subdomains count.
     */
    public function test_home(): void {
        $this->assertSame(['example.org'], settings::home_domains());
        set_config('mailhome', 'Colegio.example, @otra.example; mal dominio', self::C);
        $this->assertSame(['colegio.example', 'otra.example'], settings::home_domains());
        $this->assertTrue(settings::is_home('x@aula.colegio.example'));
        $this->assertFalse(settings::is_home('x@colegio.example.com'));
        $this->assertFalse(settings::is_home('x@example.org'));
    }

    /**
     * A tool with an address of its own writes from it and is answered there, always by Mailjet (home and Microsoft
     * too); Mailjet has to have the address or its domain, signed with DKIM; when Mailjet fails or stops, the mail waits
     * in the line instead of going by the mail of the site; and the rest goes on as before.
     */
    public function test_own_sender(): void {
        global $DB;
        $sink = $this->redirectEmails();
        $this->assertSame('nokeys', check::sender_ready('comedor@example.net'));
        $this->choose_mailjet();
        // Neither the address nor its domain is an active sender; then the domain is; then it does not sign.
        $this->assertSame('sender', check::sender_ready('comedor@example.net'));
        $domain = function (string $method, string $path): ?array {
            if (strpos($path, '/v3/REST/sender') === 0) {
                $email = urldecode(substr($path, strpos($path, 'Email=') + 6));
                return [200, ['Data' => $email === '*@example.net' ? [['Email' => '*@example.net', 'Status' => 'Active']] : []]];
            }
            return null;
        };
        $this->answer = $domain;
        $this->assertSame('ok', check::sender_ready('comedor@example.net'));
        $this->answer = fn($method, $path) => strpos($path, '/v3/REST/dns/') === 0
            ? [200, ['Data' => [['DKIMStatus' => 'Error']]]] : $domain($method, $path);
        $this->assertSame('dkim', check::sender_ready('comedor@example.net'));
        $this->answer = $domain;

        // From the page: kept as written in small letters; one Mailjet does not have is not kept.
        $_POST = ['tool' => 'mod_forum', 'do' => 'apart', 'toolfrom' => 'Comedor@example.net', 'toolname' => 'Comedor'];
        $this->assertSame([], page::save('senders'));
        $this->assertSame(['comedor@example.net', 'Comedor'], settings::sender('mod_forum'));
        $_POST = ['tool' => 'mod_forum', 'do' => 'apart', 'toolfrom' => 'cocina@otro.example', 'toolname' => ''];
        $this->assertArrayHasKey('sender:mod_forum', page::save('senders'));
        $this->assertSame(['comedor@example.net', 'Comedor'], settings::sender('mod_forum'));
        $_POST = [];
        $context = page::context('senders', [], new \moodle_url('/local/oksigeniamarandu/mail.php'), self::NOW);
        $tools = array_column($context['senders']['tools'], null, 'tool');
        $this->assertTrue($tools['mod_forum']['apart']);
        $this->assertArrayNotHasKey(self::C, $tools);

        // Out, to Microsoft past the warming, and home: all by Mailjet, from it and answered there.
        set_config('mailmsway', 'site', self::C);
        set_config('mailmswarm', 0, self::C);
        mailer::forget_lanes();
        foreach (['ana@example.com', 'luis@hotmail.com', 'pepe@example.org'] as $email) {
            $this->assertSame('mailjet', api::mail($email, 'Comedor', '<p>Hola</p>', '', [], ['component' => 'mod_forum']));
            $sends = $this->sends();
            $message = end($sends)['Messages'][0];
            $this->assertSame(['Email' => 'comedor@example.net', 'Name' => 'Comedor'], $message['From']);
            $this->assertSame(['Email' => 'comedor@example.net'], $message['ReplyTo']);
        }
        $this->assertCount(0, $sink->get_messages());
        // The answers of one mail can still go somewhere else.
        $own = ['component' => 'mod_forum', 'replyto' => 'cocina@example.org'];
        api::mail('eva@example.com', 'Comedor', '<p>Hola</p>', '', [], $own);
        $sends = $this->sends();
        $this->assertSame(['Email' => 'cocina@example.org'], end($sends)['Messages'][0]['ReplyTo']);
        // A test as that tool goes from its address.
        $this->assertTrue(check::test('eva@example.com', null, false, null, 'mod_forum')['ok']);
        $sends = $this->sends();
        $this->assertSame('comedor@example.net', end($sends)['Messages'][0]['From']['Email']);

        // The rest, as before: Microsoft and home by the mail of the site; out, from that of the organization.
        $this->assertSame('site', api::mail('rosa@hotmail.com', 'Hola', '<p>Hola</p>'));
        $this->assertSame('site', api::mail('juan@example.org', 'Hola', '<p>Hola</p>'));
        $this->assertSame('mailjet', api::mail('marta@example.com', 'Hola', '<p>Hola</p>'));
        $sends = $this->sends();
        $this->assertSame('avisos@example.net', end($sends)['Messages'][0]['From']['Email']);
        $this->assertSame(['Email' => 'secretaria@example.org'], end($sends)['Messages'][0]['ReplyTo']);
        $this->assertCount(2, $sink->get_messages());

        // Mailjet fails for a while, then stops: the mails of the tool wait, and none goes by the mail of the site.
        $this->answer = fn($method, $path) => $path === '/v3.1/send' ? [503, ['ErrorMessage' => 'Busy']] : $domain($method, $path);
        $this->assertSame('queued', api::mail('ines@example.com', 'Comedor', '<p>Hola</p>', '', [], ['component' => 'mod_forum']));
        $this->assertSame('retry', $DB->get_field(mailer::TABLE, 'waiting', ['email' => 'ines@example.com']));
        $this->answer = fn($method, $path) => $path === '/v3.1/send' ? [401, ['ErrorMessage' => 'Unauthorized']]
            : $domain($method, $path);
        $this->assertSame('queued', api::mail('olga@example.com', 'Comedor', '<p>Hola</p>', '', [], ['component' => 'mod_forum']));
        $this->assertNotNull(mailer::paused(time()));
        $calls = count($this->sends());
        $this->assertSame('queued', api::mail('pablo@example.com', 'Comedor', '<p>Hola</p>', '', [], ['component' => 'mod_forum']));
        $this->assertSame($calls, count($this->sends()));
        $this->assertSame('paused', $DB->get_field(mailer::TABLE, 'waiting', ['email' => 'pablo@example.com']));
        $tos = array_map(fn($mail) => $mail->to, $sink->get_messages());
        $this->assertEmpty(array_intersect($tos, ['ines@example.com', 'olga@example.com', 'pablo@example.com']));
        // Mailjet takes mails again: the three go from the address of the tool.
        $this->answer = $domain;
        $this->assertSame(3, mailer::process(time() + mailer::PAUSE + 300)['mailjet']);
        $sends = $this->sends();
        $this->assertSame('comedor@example.net', end($sends)['Messages'][0]['From']['Email']);

        // Back to the address of the organization.
        $_POST = ['tool' => 'mod_forum', 'do' => 'together'];
        page::save('senders');
        $_POST = [];
        $this->assertNull(settings::sender('mod_forum'));
        $this->assertSame([], settings::senders());
    }

    /**
     * The relay of the organization: once chosen, every mail by it (out, home and Microsoft, and the tools with their own
     * address), never by Mailjet; from the address of the tool or of the organization, with what comes back to a mailbox
     * that is read, the way out of one touch and a Message-ID that finds the mail; what waits, at its pace a minute and up
     * to its cap a day; a relay that takes nothing stops the pass, and one that refuses an address does not.
     */
    public function test_relay(): void {
        global $DB;
        $sink = $this->redirectEmails();
        $this->choose_mailjet();
        set_config('mailmsway', 'site', self::C);
        settings::set_relay('smtp-relay.example.org:587', 'tls', null, null, 2, 0);
        $this->assertSame(['host' => 'smtp-relay.example.org', 'port' => 587, 'secure' => 'tls', 'user' => '', 'rate' => 2,
            'cap' => 0], settings::relay());
        // Kept, but not chosen: Mailjet as before.
        $this->assertFalse(settings::relay_chosen());
        $this->assertSame('mailjet', api::mail('ana@example.com', 'Hola', '<p>Hola</p>'));
        set_config('mailway', 'relay', self::C);
        $this->assertTrue(settings::relay_chosen());
        $this->assertSame('relay', api::mail_way());
        $calls = count($this->sends());

        foreach (['eva@example.com', 'juan@example.org', 'rosa@hotmail.com'] as $email) {
            $this->assertSame('relay', api::mail($email, 'Hola', '<p>Hola</p>'));
        }
        $this->assertSame($calls, count($this->sends()));
        $messages = $sink->get_messages();
        $this->assertCount(3, $messages);
        $this->assertSame('avisos@example.net', $messages[0]->from);
        $this->assertMatchesRegularExpression('/^Reply-To: secretaria@example\.org/m', $messages[0]->header);
        $this->assertStringContainsString('baja.php', $messages[0]->header);
        $this->assertStringContainsString('<mailto:secretaria@example.org?subject=', $messages[0]->header);
        $this->assertStringContainsString('List-Unsubscribe-Post: List-Unsubscribe=One-Click', $messages[0]->header);
        $this->assertMatchesRegularExpression(
            '/^Message-ID: <mrd-\d+\.[a-z0-9]{12}\.' . mailer::site_mark() . '@example\.net>/m',
            $messages[0]->header
        );
        $this->assertStringNotContainsString('X-Mailjet', $messages[0]->header);
        $this->assertSame('relay', $DB->get_field(mailer::TABLE, 'way', ['email' => 'rosa@hotmail.com']));

        // What comes back: to the address of the organization, or to the one the site gives; a tool with its own, to it.
        $this->assertSame('avisos@example.net', settings::relay_bounce(self::C));
        set_config('relaybounce', 'devueltos@example.net', self::C);
        $this->assertSame('devueltos@example.net', settings::relay_bounce(self::C));
        settings::set_sender('mod_forum', 'comedor@example.net', 'Comedor');
        $this->assertSame('comedor@example.net', settings::relay_bounce('mod_forum'));
        $this->assertSame('relay', api::mail('ines@example.com', 'Comedor', '<p>Hola</p>', '', [], ['component' => 'mod_forum']));
        $messages = $sink->get_messages();
        $this->assertSame('comedor@example.net', end($messages)->from);
        $this->assertMatchesRegularExpression('/^Reply-To: comedor@example\.net/m', end($messages)->header);
        $this->assertSame($calls, count($this->sends()));
        // An answer, in the thread of the mail it answers; passed on with the answers to the family, but the mail to leave
        // still to the tool.
        $this->assertSame('relay', api::mail('secretaria@example.org', 'Re: Comedor', '<p>Hola</p>', '', [], [
            'component' => 'mod_forum', 'inreplyto' => '<CAB12@mail.gmail.com>', 'replyto' => 'ana@example.com']));
        $messages = $sink->get_messages();
        $header = end($messages)->header;
        $this->assertStringContainsString('In-Reply-To: <CAB12@mail.gmail.com>', $header);
        $this->assertStringContainsString('References: <CAB12@mail.gmail.com>', $header);
        $this->assertMatchesRegularExpression('/^Reply-To: ana@example\.com/m', $header);
        $this->assertStringContainsString('<mailto:comedor@example.net?subject=', $header);
        $this->assertStringNotContainsString('mailto:ana@example.com', $header);
        // A Message-ID that is not one is left out.
        api::mail('ines@example.com', 'Comedor', '<p>Hola</p>', '', [], ['component' => 'mod_forum',
            'inreplyto' => "a@b\r\nBcc: x@example.com"]);
        $messages = $sink->get_messages();
        $this->assertStringNotContainsString('In-Reply-To', end($messages)->header);

        // What waits goes at its pace: two a minute.
        foreach (['l1', 'l2', 'l3', 'l4', 'l5'] as $name) {
            $this->assertSame('queued', api::mail($name . '@example.com', 'Comedor', '<p>Hola</p>', '', [], [
                'component' => 'mod_forum', 'later' => true]));
        }
        $start = time() + MINSECS + 5;
        $this->assertSame(2, mailer::process($start)['relay']);
        $this->assertSame(0, mailer::process($start)['relay']);
        $this->assertSame(2, mailer::process($start + MINSECS + 1)['relay']);
        $this->assertSame($calls, count($this->sends()));

        // The relay takes nothing: the pass stops; the rest waits as it was.
        mailer::fake_relay_for_tests(fn() => ['server', 'SMTP connect() failed.']);
        $DB->set_field(mailer::TABLE, 'timeretry', null, ['status' => 'queued']);
        $this->assertSame('queued', api::mail('l6@example.com', 'Comedor', '<p>Hola</p>', '', [], [
            'component' => 'mod_forum', 'later' => true]));
        $counts = mailer::process($start + 3 * MINSECS);
        $this->assertSame([0, 1], [$counts['relay'], $counts['waiting']]);
        $this->assertSame('retry', $DB->get_field(mailer::TABLE, 'waiting', ['email' => 'l5@example.com']));
        $this->assertNull($DB->get_field(mailer::TABLE, 'waiting', ['email' => 'l6@example.com']));
        // It refuses one address: that one waits, and the next goes on.
        mailer::fake_relay_for_tests(fn($mail) => $mail->getToAddresses()[0][0] === 'l6@example.com' ? ['address', '550 no']
            : true);
        $DB->set_field(mailer::TABLE, 'timeretry', null, ['status' => 'queued']);
        $this->assertSame('queued', api::mail('l7@example.com', 'Comedor', '<p>Hola</p>', '', [], [
            'component' => 'mod_forum', 'later' => true]));
        $DB->set_field(mailer::TABLE, 'timeretry', null, ['email' => 'l5@example.com']);
        $counts = mailer::process($start + 5 * MINSECS);
        $this->assertSame([1, 1], [$counts['relay'], $counts['waiting']]);
        $this->assertSame('retry', $DB->get_field(mailer::TABLE, 'waiting', ['email' => 'l6@example.com']));

        // To one person, the relay failing: from the organization, by the mail of the site at once; from a tool with its
        // own address, it waits and tries the relay again.
        mailer::fake_relay_for_tests(fn() => ['server', 'SMTP connect() failed.']);
        $before = count($sink->get_messages());
        $this->assertSame('site', api::mail('marta@example.com', 'Hola', '<p>Hola</p>'));
        $this->assertCount($before + 1, $sink->get_messages());
        $this->assertSame('queued', api::mail('pablo@example.com', 'Comedor', '<p>Hola</p>', '', [], ['component' => 'mod_forum']));
        $this->assertSame('retry', $DB->get_field(mailer::TABLE, 'waiting', ['email' => 'pablo@example.com']));

        // Past the cap of the day, what waits waits for the next day; one to a person goes.
        mailer::fake_relay_for_tests(null);
        set_config('relaycap', 1, self::C);
        $DB->delete_records(mailer::TABLE, ['status' => 'queued']);
        $this->assertSame('queued', api::mail('l8@example.com', 'Comedor', '<p>Hola</p>', '', [], [
            'component' => 'mod_forum', 'later' => true]));
        $DB->set_field(mailer::TABLE, 'timeretry', null, ['status' => 'queued']);
        mailer::process($start + 7 * MINSECS);
        $this->assertSame('day', $DB->get_field(mailer::TABLE, 'waiting', ['email' => 'l8@example.com']));
        $this->assertSame('relay', api::mail('nora@example.com', 'Hola', '<p>Hola</p>'));
        $this->assertSame($calls, count($this->sends()));

        // A test of the page goes by the relay, and its text does not say Mailjet.
        $this->assertSame('relay', check::test('prueba@example.com', null, false)['way']);
        $messages = $sink->get_messages();
        $this->assertSame('prueba@example.com', end($messages)->to);
        $this->assertStringNotContainsString('Mailjet', end($messages)->body);

        // The page says it, with the address of each tool; one of its own is kept without asking Mailjet.
        $context = page::context('', [], new \moodle_url('/local/oksigeniamarandu/mail.php'), time());
        $this->assertSame([true, false, false], [$context['route']['relay'], $context['route']['site'],
            $context['route']['mailjet']]);
        $this->assertStringContainsString('smtp-relay.example.org', $context['route']['outrelay']);
        $tools = array_column($context['senders']['tools'], null, 'tool');
        $this->assertStringContainsString('by the server of the organization', $tools['mod_forum']['shown']);
        $_POST = ['tool' => 'mod_forum', 'do' => 'apart', 'toolfrom' => 'cocina@example.net', 'toolname' => 'Cocina'];
        $calls = count($this->calls);
        $this->assertSame([], page::save('senders'));
        $_POST = [];
        $this->assertSame(['cocina@example.net', 'Cocina'], settings::sender('mod_forum'));
        $this->assertCount($calls, $this->calls);
    }
}
