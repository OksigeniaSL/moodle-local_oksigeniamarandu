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

namespace local_oksigeniamarandu\local;

use local_oksigeniamarandu\api;
use local_oksigeniamarandu\local\mail\events;
use local_oksigeniamarandu\local\mail\mailer;
use local_oksigeniamarandu\local\mail\relaywatch;
use local_oksigeniamarandu\local\mail\settings;

/**
 * Tests of what is told when the mail does not go: to whoever runs the site, by the mail of the site, when the oldest
 * mail that fails has waited half an hour, when mails are given up and when the mail goes again, once each; and to
 * the tool of each mail that does not arrive for good. Addresses are made up.
 *
 * @package    local_oksigeniamarandu
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\mail\relaywatch
 */
#[\PHPUnit\Framework\Attributes\CoversClass(relaywatch::class)]
final class relaywatch_test extends \advanced_testcase {
    /** The plugin, which listens here as a tool. */
    private const C = 'local_oksigeniamarandu';

    /** @var string|true What the relay of the tests says: true, it took it; else what it said, taking nothing. */
    private $relay = true;

    /**
     * The relay of the organization, chosen, from its address; one that the test makes fail or work.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid');
        require_once(__DIR__ . '/../fixtures/listening_plugin.php');
        require_once(__DIR__ . '/../fixtures/listening_plugin_lib.php');
        listening_plugin::forget();
        set_config('mjfrom', 'avisos@example.net', self::C);
        set_config('mjfromname', 'Colegio de ejemplo', self::C);
        set_config('capemail', 'direccion@example.org', self::C);
        settings::set_relay('smtp-relay.example.org:587');
        set_config('mailway', 'relay', self::C);
        $test = $this;
        mailer::fake_relay_for_tests(function () use ($test) {
            return $test->relay === true ? true : ['server', $test->relay];
        });
    }

    /**
     * The relay of the tests goes.
     */
    protected function tearDown(): void {
        mailer::fake_relay_for_tests(null);
        parent::tearDown();
    }

    /**
     * Whoever runs the site hears, by the mail of the site, when the relay does not take the mails for half an hour,
     * when they are given up (one of a send to many after three days, not one) and when the mail goes again; once each.
     */
    public function test_watch(): void {
        global $DB;
        $start = time();
        $this->relay = '421 4.7.0 Try again later';
        $this->assertSame('queued', api::mail('ana@example.com', 'Para todos', '<p>Hola</p>', '', [], ['component' => self::C,
            'bulk' => true]));
        $this->assertSame('queued', api::mail('luis@example.com', 'Para todos', '<p>Hola</p>', '', [], ['component' => self::C,
            'bulk' => true]));
        $DB->set_field(mailer::TABLE, 'timequeued', $start, []);
        $sink = $this->redirectEmails();
        // The relay takes nothing: the pass stops at the first, which waits to be tried again.
        mailer::process($start);
        $this->assertSame(1, $DB->count_records(mailer::TABLE, ['status' => 'queued', 'waiting' => 'retry']));
        $this->assertCount(0, $sink->get_messages());

        // Half an hour later, still failing: told once, by the mail of the site.
        $soon = $start + relaywatch::STUCK + MINSECS;
        $DB->set_field(mailer::TABLE, 'timeretry', $soon, []);
        mailer::process($soon);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('direccion@example.org', $messages[0]->to);
        $this->assertStringContainsString('Colegio de ejemplo', $messages[0]->subject);
        $this->assertStringContainsString('421 4.7.0', quoted_printable_decode($messages[0]->body));
        $this->assertSame('site', $DB->get_field(mailer::TABLE, 'way', ['email' => 'direccion@example.org']));
        $this->assertNotEmpty(relaywatch::state()['warned']);
        $DB->set_field(mailer::TABLE, 'timeretry', $soon + HOURSECS, ['email' => 'luis@example.com']);
        $DB->set_field(mailer::TABLE, 'timeretry', $soon + HOURSECS, ['email' => 'ana@example.com']);
        mailer::process($soon + HOURSECS);
        $this->assertCount(1, $sink->get_messages());

        // A day later, one of a send to many does not give up yet.
        $DB->set_field(mailer::TABLE, 'timeretry', $start + DAYSECS + HOURSECS, ['email' => 'ana@example.com']);
        mailer::process($start + DAYSECS + HOURSECS);
        $this->assertSame('queued', $DB->get_field(mailer::TABLE, 'status', ['email' => 'ana@example.com']));
        $this->assertCount(1, $sink->get_messages());

        // Three days later it does: its tool hears it, and so does whoever runs the site, once.
        $late = $start + mailer::GIVEUPBULK + HOURSECS;
        $DB->set_field(mailer::TABLE, 'timeretry', $late, ['status' => 'queued']);
        mailer::process($late);
        $this->assertSame('failed', $DB->get_field(mailer::TABLE, 'status', ['email' => 'ana@example.com']));
        $this->assertSame(['ana@example.com', 'failed'], array_slice(listening_plugin::$mail[0], 0, 2));
        $messages = $sink->get_messages();
        $this->assertCount(2, $messages);
        $this->assertSame(1, relaywatch::state()['gaveup']);
        $this->assertNotEmpty(relaywatch::state()['toldgaveup']);
        mailer::process($late + 30);
        $this->assertCount(2, $sink->get_messages());

        // The relay takes mails again: told once, with what was lost.
        $this->relay = true;
        $this->assertSame('queued', api::mail('eva@example.com', 'Para todos', '<p>Hola</p>', '', [], ['component' => self::C,
            'bulk' => true]));
        mailer::process($late + MINSECS);
        // The mail of Eva went by the relay of the tests, which keeps nothing: the three are those of the site.
        $messages = $sink->get_messages();
        $this->assertCount(3, $messages);
        $this->assertSame(['direccion@example.org'], array_values(array_unique(array_map(
            fn($message) => $message->to,
            $messages
        ))));
        $this->assertStringContainsString('Colegio de ejemplo', end($messages)->subject);
        $this->assertSame([], relaywatch::state());
        $sink->close();
    }

    /**
     * Without addresses for the limits, the administrators hear it.
     */
    public function test_emails(): void {
        global $CFG;
        set_config('capemail', '', self::C);
        // The account of the server (nologin, which the cron runs as) and a suspended one are administrators nobody reads.
        $server = $this->getDataGenerator()->create_user(['auth' => 'nologin', 'email' => 'servidor@example.org']);
        $away = $this->getDataGenerator()->create_user(['suspended' => 1, 'email' => 'fuera@example.org']);
        set_config('siteadmins', implode(',', [get_admin()->id, $server->id, $away->id]));
        $this->assertSame([\core_text::strtolower(get_admin()->email)], relaywatch::emails());
        $this->assertSame([(int)get_admin()->id], array_map(fn($user) => (int)$user->id, proposals::site_people()));
        $this->assertNotEmpty($CFG->siteadmins);
    }

    /**
     * Every mail that does not arrive for good is told to its tool: what came back refused for who sent it (not for the
     * address, which is not noted), and what the line could not read.
     */
    public function test_told(): void {
        global $DB;
        $sink = $this->redirectEmails();
        $this->assertSame('relay', api::mail('ana@example.com', 'El comedor', '<p>Hola</p>', '', [], ['component' => self::C,
            'ref' => 'welcome']));
        $sink->close();
        $row = $DB->get_record(mailer::TABLE, ['email' => 'ana@example.com']);
        $report = "Reporting-MTA: dns; googlemail.com\n\nFinal-Recipient: rfc822; ana@example.com\nAction: failed\n"
            . "Status: 5.7.26\nDiagnostic-Code: smtp; 550 5.7.26 Unauthenticated email is not accepted (DMARC)\n";
        events::returned(
            self::C,
            $report,
            'Message-ID: <mrd-' . $row->id . '.abc.' . mailer::site_mark() . '@example.net>',
            time(),
            time(),
            false
        );
        $this->assertSame('failed', $DB->get_field(mailer::TABLE, 'status', ['id' => $row->id]));
        $this->assertSame(['ana@example.com', 'failed', 'welcome'], [listening_plugin::$mail[0][0], listening_plugin::$mail[0][1],
            listening_plugin::$mail[0][3]]);
        $this->assertStringStartsWith('refused: 5.7.26', listening_plugin::$mail[0][2]);
        $this->assertNull(events::state('ana@example.com'));

        $id = $DB->insert_record(mailer::TABLE, (object)['component' => self::C, 'ref' => 'menu', 'email' => 'luis@example.com',
            'subject' => 'Roto', 'status' => 'queued', 'payload' => 'no es JSON', 'timequeued' => time()]);
        mailer::process(time());
        $this->assertSame('failed', $DB->get_field(mailer::TABLE, 'status', ['id' => $id]));
        $this->assertSame(['luis@example.com', 'failed', 'unreadable', 'menu'], array_slice(listening_plugin::$mail[1], 0, 4));
    }
}
