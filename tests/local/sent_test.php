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
use local_oksigeniamarandu\local\mail\mailer;
use local_oksigeniamarandu\local\mail\sent;
use local_oksigeniamarandu\local\mail\sent_page;
use local_oksigeniamarandu\local\mail\settings;

/**
 * Tests of «Mail sent»: the copy of each mail as it went, the mails a tool sent by itself, the copy apart of what goes
 * from the organization, the search and how long copies stay. Addresses and people are made up.
 *
 * @package    local_oksigeniamarandu
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\mail\sent
 */
#[\PHPUnit\Framework\Attributes\CoversClass(sent::class)]
final class sent_test extends \advanced_testcase {
    /** The plugin. */
    private const C = 'local_oksigeniamarandu';

    /**
     * The relay of the organization, chosen, from its address.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid');
        set_config('mjfrom', 'avisos@example.net', self::C);
        set_config('mjfromname', 'Colegio de ejemplo', self::C);
        settings::set_relay('smtp-relay.example.org:587');
        set_config('mailway', 'relay', self::C);
    }

    /**
     * A mail keeps its copy as it went: subject, HTML, text, from, answers and its Message-ID; its pictures and
     * attachments, once for all the mails that carry them. A mail that waited in the line, too.
     */
    public function test_copy(): void {
        global $DB;
        $sink = $this->redirectEmails();
        $files = [['name' => 'menu.pdf', 'mime' => 'application/pdf', 'data' => '%PDF-1.4 menú']];
        $images = [['cid' => 'logo', 'name' => 'logo.png', 'mime' => 'image/png', 'data' => 'not really a png']];
        foreach (['ana@example.com', 'luis@example.com'] as $email) {
            $this->assertSame('relay', api::mail($email, 'El comedor', '<p>Hola <img src="cid:logo"></p>', 'Hola', $images, [
                'component' => self::C, 'files' => $files]));
        }
        $sink->close();
        $row = $DB->get_record(mailer::TABLE, ['email' => 'ana@example.com']);
        $copy = sent::read($row);
        $this->assertSame('El comedor', $copy['subject']);
        $this->assertSame('<p>Hola <img src="cid:logo"></p>', $copy['html']);
        $this->assertSame('Hola', $copy['text']);
        $this->assertSame('avisos@example.net', $copy['from']);
        $this->assertSame('Colegio de ejemplo', $copy['fromname']);
        $this->assertSame('menu.pdf', $copy['files'][0]['name']);
        $this->assertSame(strlen('%PDF-1.4 menú'), $copy['files'][0]['size']);
        $this->assertSame('%PDF-1.4 menú', sent::file($copy['files'][0]['file'])->get_content());
        $this->assertMatchesRegularExpression('/^mrd-' . $row->id . '\.[a-z0-9]{12}\.[a-f0-9]{6}@example\.net$/', $row->messageid);
        $fs = get_file_storage();
        $this->assertCount(2, $fs->get_area_files(\context_system::instance()->id, self::C, sent::AREA, 0, 'id', false));

        // The page draws it with its picture inside and its links apart, and offers its attachment.
        $filter = ['q' => '', 'tool' => '', 'state' => '', 'from' => 0, 'to' => 0, 'page' => 0];
        $letter = sent_page::letter($row, time(), $filter, new \moodle_url('/local/oksigeniamarandu/sent.php'));
        $this->assertStringContainsString('src="data:image/png;base64,', $letter['html']);
        $this->assertStringStartsWith('<base target="_blank">', $letter['html']);
        // Kept encrypted.
        $this->assertStringNotContainsString('El comedor', (string)$row->payload);
        $this->assertSame('menu.pdf', $letter['files'][0]['name']);
        $this->assertStringContainsString('/mailsent/', $letter['files'][0]['url']);
        $this->assertSame('sent', $letter['state']);

        // What waited in the line, once it goes.
        $sink = $this->redirectEmails();
        $this->assertSame('queued', api::mail('eva@example.com', 'Para todos', '<p>Hola a todos</p>', '', [], [
            'component' => self::C, 'bulk' => true]));
        $queued = $DB->get_record(mailer::TABLE, ['email' => 'eva@example.com']);
        $this->assertSame('Para todos', sent::read($queued)['subject']);
        mailer::process(time());
        $sink->close();
        $done = $DB->get_record(mailer::TABLE, ['email' => 'eva@example.com']);
        $this->assertSame('sent', $done->status);
        $this->assertSame('<p>Hola a todos</p>', sent::read($done)['html']);
        $this->assertSame('avisos@example.net', sent::read($done)['from']);
    }

    /**
     * What goes from the address of the organization has a copy apart, by the same way, to the address of the copies:
     * «Copy to …», its links without their address, without the way to leave, a Message-ID that finds nothing, and no
     * line of its own. Not of a tool with its own address, nor of a test.
     */
    public function test_copy_apart(): void {
        global $DB;
        $this->assertTrue(settings::set_copy_to('Direccion@example.org'));
        $this->assertFalse(settings::set_copy_to('no es una dirección'));
        $this->assertSame('direccion@example.org', settings::copy_to());
        $sink = $this->redirectEmails();
        $html = '<p>Hola</p><a href="https://example.net/familia?k=123" style="color:red">Ver su comida</a>';
        $this->assertSame('relay', api::mail(
            'ana@example.com',
            'El comedor',
            $html,
            'Hola. https://example.net/familia?k=123',
            [],
            ['component' => self::C, 'unsubscribe' => 'https://example.net/baja?k=123']
        ));
        $messages = $sink->get_messages();
        $sink->close();
        $this->assertCount(2, $messages);
        [$letter, $copy] = $messages;
        $this->assertSame('ana@example.com', $letter->to);
        $this->assertSame('direccion@example.org', $copy->to);
        $this->assertSame('Copy to ana@example.com: El comedor', $copy->subject);
        $this->assertStringContainsString('List-Unsubscribe', $letter->header);
        // Its language said, so that a mail program does not guess it from a few lines.
        $this->assertStringContainsString('Content-Language: en', $letter->header);
        $this->assertStringNotContainsString('List-Unsubscribe', $copy->header);
        $this->assertMatchesRegularExpression('/^Message-ID: <mrdc-\d+\./m', $copy->header);
        $this->assertStringNotContainsString('k=123', quoted_printable_decode($copy->body));
        $this->assertStringContainsString('Ver su comida', quoted_printable_decode($copy->body));
        $this->assertSame(1, $DB->count_records(mailer::TABLE));
        $row = $DB->get_record(mailer::TABLE, ['email' => 'ana@example.com']);
        $this->assertSame('direccion@example.org', sent::read($row)['copyto']);
        // On the page, the links of its reader are text.
        $page = sent_page::letter(
            $row,
            time(),
            ['q' => '', 'tool' => '', 'state' => '', 'from' => 0, 'to' => 0, 'page' => 0],
            new \moodle_url('/local/oksigeniamarandu/sent.php')
        );
        $this->assertStringNotContainsString('k=123', $page['html']);
        $this->assertStringContainsString('Ver su comida', $page['html']);

        // Nor from the address of a tool, nor a test.
        settings::set_sender('mod_forum', 'comedor@example.net', 'Comedor');
        $sink = $this->redirectEmails();
        $this->assertSame('relay', api::mail('luis@example.com', 'Comedor', '<p>Hola</p>', '', [], ['component' => 'mod_forum']));
        $this->assertTrue(mailer::test(
            ['email' => 'eva@example.com', 'subject' => 'Prueba', 'html' => '<p>Prueba</p>'],
            time()
        )['ok']);
        $this->assertCount(2, $sink->get_messages());
        // Nor a test of the page or of the line, by the way the address goes now.
        $this->assertTrue(\local_oksigeniamarandu\local\mail\check::test('rosa@example.com', time(), true)['ok']);
        $this->assertCount(3, $sink->get_messages());
        $sink->close();
        $this->assertTrue(settings::set_copy_to(''));
        $this->assertSame('', settings::copy_to());
    }

    /**
     * A tool that sends by itself notes its mails, with their pictures inside and their attachments, and later says what
     * became of each, by its id or its Message-ID; only of its own.
     */
    public function test_log(): void {
        global $DB;
        $png = 'not really a png';
        $id = api::mail_log(
            'local_oksigeniaeguahe',
            'Rosa@Example.com',
            'Su visita',
            '<p><img src="cid:cartel"></p>',
            'Visita',
            ['messageid' => '<eguahe.42.abc@example.net>', 'from' => 'admisiones@example.net', 'bcc' => 'equipo@example.net',
            'files' => [['name' => 'cartel.png', 'mime' => 'image/png', 'data' => $png, 'cid' => 'cartel'],
            ['name' => 'plano.pdf', 'mime' => 'application/pdf', 'data' => '%PDF']],
            'time' => 1796407200]
        );
        $this->assertGreaterThan(0, $id);
        $row = $DB->get_record(mailer::TABLE, ['id' => $id]);
        $this->assertSame(
            ['rosa@example.com', 'own', 'sent', 'eguahe.42.abc@example.net', '1796407200'],
            [$row->email, $row->way, $row->status, $row->messageid, (string)$row->timesent]
        );
        $copy = sent::read($row);
        $this->assertSame('cartel', $copy['images'][0]['cid']);
        $this->assertSame('plano.pdf', $copy['files'][0]['name']);
        $this->assertSame('equipo@example.net', $copy['bcc']);
        $this->assertSame(0, api::mail_log('local_oksigeniaeguahe', 'no es una dirección', 'X', '<p>X</p>'));

        $this->assertFalse(api::mail_log_status('local_oksigeniameals', 'eguahe.42.abc@example.net', 'bounced', '5.1.1'));
        $this->assertFalse(api::mail_log_status('local_oksigeniaeguahe', $id, 'lost'));
        $this->assertTrue(api::mail_log_status(
            'local_oksigeniaeguahe',
            '<eguahe.42.abc@example.net>',
            'bounced',
            '5.1.1 No such user'
        ));
        $row = $DB->get_record(mailer::TABLE, ['id' => $id]);
        $this->assertSame(['bounced', 'bounce', '5.1.1 No such user'], sent::state($row, time()));
        $this->assertTrue(api::mail_log_status('local_oksigeniaeguahe', $id, 'returned', '5.2.2 Mailbox full'));
        $this->assertSame(['bounced', 'failed', '5.2.2 Mailbox full'], sent::state($DB->get_record(
            mailer::TABLE,
            ['id' => $id]
        ), time()));
        // A program outside the platform, with its own name.
        $other = sent::log('felicitaciones', 'luis@example.com', 'Felices fiestas', '<p>Felices fiestas</p>');
        $this->assertSame('Felicitaciones', sent_page::tool_name('felicitaciones'));
        $this->assertSame('delivered', sent::state($DB->get_record(mailer::TABLE, ['id' => $other]), time() + DAYSECS)[0]);
    }

    /**
     * The list: by a name (of an account, of the families or of a child of the family), an address or the subject; by
     * tool, by what became of the mails and by days; how many of each, and the newest first.
     */
    public function test_search(): void {
        global $DB;
        $now = time();
        $ana = $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Pérez',
            'email' => 'ana@example.com']);
        // Ten days ago, in the morning: every line is a day old.
        $day = usergetmidnight($now - 10 * DAYSECS) + 10 * HOURSECS;
        $one = sent::log(
            'local_oksigeniameals',
            'ana@example.com',
            'El comedor de enero',
            '<p>Enero</p>',
            '',
            ['time' => $day, 'userid' => $ana->id]
        );
        $two = sent::log(
            'local_oksigeniaeguahe',
            'luis@example.com',
            'Su visita',
            '<p>Visita</p>',
            '',
            ['time' => $day + HOURSECS]
        );
        $three = sent::log(
            'felicitaciones',
            'rosa@example.com',
            'Felices fiestas',
            '<p>Fiestas</p>',
            '',
            ['time' => $day + DAYSECS]
        );
        sent::log_status('local_oksigeniaeguahe', $two, 'bounced', '5.1.1');
        if ($DB->get_manager()->table_exists('local_oksigeniafamily_adult')) {
            $familyid = \local_oksigeniafamily\api::create_family();
            \local_oksigeniafamily\api::add_adult($familyid, ['firstname' => 'Rosa', 'lastname' => 'Gil',
                'email' => 'rosa@example.com']);
            $DB->insert_record('local_oksigeniafamily_child', (object)['familyid' => $familyid, 'firstname' => 'Leo',
                'lastname' => 'Gil', 'status' => 'active', 'timecreated' => $now, 'timemodified' => $now]);
            $this->assertSame([$three], array_map(
                fn($row) => (int)$row->id,
                sent::search(['q' => 'Leo Gil'], $now)['rows']
            ));
            $this->assertSame('Rosa Gil', sent::names([$DB->get_record(mailer::TABLE, ['id' => $three])])[$three]);
        }
        $ids = fn(array $filter) => array_map(fn($row) => (int)$row->id, sent::search($filter, $now)['rows']);
        $this->assertSame([$three, $two, $one], $ids([]));
        $this->assertSame([$one], $ids(['q' => 'ana pérez']));
        $this->assertSame([$two], $ids(['q' => 'luis@']));
        $this->assertSame([$three], $ids(['q' => 'fiestas']));
        $this->assertSame([$two], $ids(['tool' => 'local_oksigeniaeguahe']));
        $this->assertSame([$two], $ids(['state' => 'bounced']));
        $this->assertSame([$three, $one], $ids(['state' => 'delivered']));
        $this->assertSame([$two, $one], $ids(['from' => $day, 'to' => $day]));
        $this->assertSame([$three], $ids(['from' => $day + DAYSECS]));
        $found = sent::search(['tool' => 'felicitaciones'], $now);
        $this->assertSame(1, $found['total']);
        $tools = $found['tools'];
        ksort($tools);
        $this->assertSame(['felicitaciones' => 1, 'local_oksigeniaeguahe' => 1, 'local_oksigeniameals' => 1], $tools);
        $this->assertSame(1, $found['states']['delivered']);
        $this->assertSame('Ana Pérez', sent::names([$DB->get_record(mailer::TABLE, ['id' => $one])])[$one]);

        // The page: its chips with their counts, and the address that keeps what is asked.
        $list = sent_page::list(
            ['q' => '', 'tool' => '', 'state' => 'bounced', 'from' => 0, 'to' => 0, 'page' => 0],
            $now,
            new \moodle_url('/local/oksigeniamarandu/sent.php')
        );
        $this->assertCount(1, $list['rows']);
        $this->assertSame('bounced', $list['rows'][0]['state']);
        $this->assertStringContainsString('state=bounced', $list['rows'][0]['url']);
        // Only one tool came back: no chips of tools; with all the mails, three tools and their chips.
        $this->assertFalse($list['hastools']);
        $all = sent_page::list(
            ['q' => '', 'tool' => '', 'state' => '', 'from' => 0, 'to' => 0, 'page' => 0],
            $now,
            new \moodle_url('/local/oksigeniamarandu/sent.php')
        );
        $this->assertTrue($all['hastools']);
        $this->assertCount(4, $all['tools']);
        $this->assertSame('', $all['none']);

        // Who left these mails: the tool did what it had to, not a failure in red.
        $left = sent::log('local_oksigeniameals', 'eva@example.com', 'El comedor', '<p>Hola</p>', '', ['status' => 'failed',
            'error' => 'optedout']);
        $quiet = sent_page::list(
            ['q' => 'eva@', 'tool' => '', 'state' => '', 'from' => 0, 'to' => 0, 'page' => 0],
            $now,
            new \moodle_url('/local/oksigeniamarandu/sent.php')
        );
        $this->assertSame(['failed', true], [$quiet['rows'][0]['state'], $quiet['rows'][0]['quiet']]);
        $this->assertFalse($list['rows'][0]['quiet']);
        $this->assertGreaterThan(0, $left);
    }

    /**
     * The copies go after KEEP days, and the files no copy carried since; the lines stay.
     */
    public function test_forget(): void {
        global $DB;
        $now = time();
        $old = sent::log('felicitaciones', 'luis@example.com', 'Felices fiestas', '<p>Fiestas</p>', '', [
            'time' => $now - sent::KEEP - DAYSECS, 'files' => [['name' => 'tarjeta.png', 'mime' => 'image/png', 'data' => 'x']]]);
        $new = sent::log('felicitaciones', 'ana@example.com', 'Felices fiestas', '<p>Fiestas</p>', '', ['time' => $now]);
        $fs = get_file_storage();
        $file = $fs->get_area_files(\context_system::instance()->id, self::C, sent::AREA, 0, 'id', false);
        reset($file)->set_timemodified($now - sent::KEEP - DAYSECS);
        sent::forget($now);
        $this->assertNull(sent::read($DB->get_record(mailer::TABLE, ['id' => $old])));
        $this->assertNotNull(sent::read($DB->get_record(mailer::TABLE, ['id' => $new])));
        $this->assertSame(2, $DB->count_records(mailer::TABLE));
        $this->assertCount(0, $fs->get_area_files(\context_system::instance()->id, self::C, sent::AREA, 0, 'id', false));
        $letter = sent_page::letter($DB->get_record(mailer::TABLE, ['id' => $old]), $now, ['q' => '', 'tool' => '', 'state' => '',
            'from' => 0, 'to' => 0, 'page' => 0], new \moodle_url('/local/oksigeniamarandu/sent.php'));
        $this->assertFalse($letter['hascopy']);
        $this->assertStringContainsString('90', $letter['nocopy']);
    }
}
