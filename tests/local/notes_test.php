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

/**
 * «No entiendo algo»: doubts by piece, their answer pinned or not, the help of a piece and the notes without a place.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\notes
 * @covers     \local_oksigeniamarandu\external\notes
 */
#[\PHPUnit\Framework\Attributes\CoversClass(notes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_oksigeniamarandu\external\notes::class)]
final class notes_test extends \advanced_testcase {
    /**
     * A doubt about a piece, as the page sends it.
     *
     * @param int $userid
     * @param string $text
     * @param string $name
     * @param string $label
     * @return int
     */
    private function doubt(int $userid, string $text, string $name = 'loan.renew', string $label = 'Renovar'): int {
        return proposals::save(
            $userid,
            'local_oksigeniamarandu',
            'Ficha del préstamo',
            'https://www.example.com/moodle/local/oksigeniamarandu/index.php?x=1',
            $text,
            '',
            'doubt',
            '',
            0,
            json_encode([['name' => $name, 'text' => $label, 'css' => 'button', 'tag' => 'button']])
        );
    }

    /**
     * Two people ask about the same piece; one answer reaches both, stays on the piece for everyone and becomes its help.
     */
    public function test_answer_together(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $ruben = $this->getDataGenerator()->create_user(['firstname' => 'Rubén', 'alternatename' => '']);
        $marcos = $this->getDataGenerator()->create_user(['firstname' => 'Marcos', 'alternatename' => '']);
        $carmen = $this->getDataGenerator()->create_user(['firstname' => 'Carmen', 'alternatename' => '']);
        $other = $this->getDataGenerator()->create_user();
        $a = $this->doubt((int)$ruben->id, '¿Renovar cambia la fecha?');
        $b = $this->doubt((int)$marcos->id, '¿Cuántas veces se puede renovar?');
        $this->assertSame('loan.renew', $DB->get_field(proposals::TABLE, 'piece', ['id' => $a]));
        $this->assertFalse($DB->record_exists(proposals::TABLE, ['id' => $a, 'kind' => 'idea']));
        $groups = notes::groups(time());
        $this->assertCount(1, $groups);
        $this->assertCount(2, $groups[0]['doubts']);
        $this->assertNull($groups[0]['help']);

        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/told/');
        $noteid = notes::answer([$a, $b], 'Amplía la fecha 15 días; una vez.', true, true, (int)$carmen->id);
        $this->assertGreaterThan(0, $noteid);
        $this->runAdhocTasks('\local_oksigeniamarandu\task\proposal_tell');
        $messages = array_values(array_filter($sink->get_messages(), fn($m) => $m->eventtype === 'proposalanswer'));
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('oks-nota-' . $noteid, $messages[0]->contexturl);
        $this->assertSame([], notes::groups(time()));
        $help = notes::help('local_oksigeniamarandu', 'loan.renew');
        $this->assertSame('Amplía la fecha 15 días; una vez.', $help['text']);
        $this->assertTrue($help['own']);

        // Everyone sees it on the page; the line says who asked and who answered.
        $seen = notes::for_page('local_oksigeniamarandu', '/local/oksigeniamarandu/other.php', (int)$other->id, false);
        $this->assertCount(1, $seen);
        $this->assertSame(['¿Renovar cambia la fecha?', '¿Cuántas veces se puede renovar?'], $seen[0]['questions']);
        // Whoever did not ask does not see who did.
        $this->assertStringContainsString('Carmen', $seen[0]['line']);
        $this->assertStringNotContainsString('Rubén', $seen[0]['line']);
        $mine = notes::for_page('local_oksigeniamarandu', '/x.php', (int)$ruben->id, false);
        $this->assertStringContainsString('Marcos', $mine[0]['line']);
    }

    /**
     * An answer undone before anybody heard it: the doubts wait again, the note goes and the help is as it was.
     */
    public function test_undo_answer(): void {
        global $DB;
        $this->resetAfterTest();
        $ruben = $this->getDataGenerator()->create_user(['firstname' => 'Rubén', 'alternatename' => '']);
        $carmen = $this->getDataGenerator()->create_user();
        $first = $this->doubt((int)$ruben->id, '¿Renovar cambia la fecha?');
        notes::answer([$first], 'Primera ayuda.', true, true, (int)$carmen->id);
        $this->assertSame('Primera ayuda.', notes::help('local_oksigeniamarandu', 'loan.renew')['text']);
        $DB->set_field(proposals::TABLE, 'timetold', time(), ['id' => $first]);
        $second = $this->doubt((int)$ruben->id, '¿Y dos veces?');
        $noteid = notes::answer([$second], 'Solo una vez.', true, true, (int)$carmen->id);
        $seal = notes::sealed($noteid);
        $this->assertTrue($seal['undo']);
        $this->assertStringContainsString('Rubén', $seal['text']);
        $this->assertSame('Solo una vez.', notes::help('local_oksigeniamarandu', 'loan.renew')['text']);
        $this->assertTrue(notes::undo_answer($noteid));
        $this->assertSame('new', $DB->get_field(proposals::TABLE, 'status', ['id' => $second]));
        $this->assertFalse($DB->record_exists(notes::TABLE, ['id' => $noteid]));
        $this->assertSame('Primera ayuda.', notes::help('local_oksigeniamarandu', 'loan.renew')['text']);
        // Once heard, it stays.
        $noteid = notes::answer([$second], 'Solo una vez.', false, false, (int)$carmen->id);
        $DB->set_field(proposals::TABLE, 'timetold', time(), ['id' => $second]);
        $this->assertFalse(notes::undo_answer($noteid));
        $this->assertFalse(notes::sealed($noteid)['undo']);
    }

    /**
     * An answer only for whoever asked; a note of the centre pinned by words only shows on its page.
     */
    public function test_private_and_words(): void {
        $this->resetAfterTest();
        $ruben = $this->getDataGenerator()->create_user();
        $carmen = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $id = $this->doubt((int)$ruben->id, '¿Qué es esto?', '', 'Bloquear lector');
        notes::answer([$id], 'Le impide pedir libros nuevos.', false, false, (int)$carmen->id);
        $path = '/local/oksigeniamarandu/index.php';
        $this->assertCount(1, notes::for_page('local_oksigeniamarandu', $path, (int)$ruben->id, false));
        $this->assertCount(0, notes::for_page('local_oksigeniamarandu', $path, (int)$other->id, false));
        $this->assertCount(1, notes::for_page('local_oksigeniamarandu', $path, (int)$carmen->id, true));
        $this->assertCount(0, notes::for_page('local_oksigeniamarandu', '/elsewhere.php', (int)$ruben->id, false));
        $this->assertNull(notes::help('local_oksigeniamarandu', 'text:Bloquear lector'));

        $pin = notes::pin(
            'local_oksigeniamarandu',
            notes::key('', 'Multa'),
            'Multa',
            $path,
            'Aquí no se cobran multas.',
            (int)$carmen->id
        );
        $notes = notes::for_page('local_oksigeniamarandu', $path, (int)$other->id, false);
        $this->assertSame([$pin], array_column($notes, 'id'));
        $this->assertSame('text:Multa', $notes[0]['piece']);
        $this->assertSame(2, notes::count('local_oksigeniamarandu'));
    }

    /**
     * The help of a piece: the tool's comes first and an answer does not replace it; its votes count.
     */
    public function test_help_and_votes(): void {
        $this->resetAfterTest();
        $this->assertSame('/local/x/view.php', notes::path('https://www.example.com/moodle/local/x/view.php?id=3#a'));
        $this->assertSame('loan.renew', notes::key('loan.renew', 'Renovar'));
        $this->assertSame('text:Renovar ahora', notes::key('', "  Renovar\n ahora "));
        notes::vote('local_oksigeniamarandu', 'loan.renew', false);
        notes::vote('local_oksigeniamarandu', 'loan.renew', false);
        notes::vote('local_oksigeniamarandu', 'loan.renew', true);
        $this->assertSame(2, notes::missed('local_oksigeniamarandu', 'loan.renew'));
        $this->assertNull(notes::help('local_oksigeniamarandu', 'loan.renew'));
        $this->assertFalse(notes::tool_has_help('local_oksigeniamarandu', 'loan.renew'));
    }

    /**
     * A note missed on its page and not seen for a while has no place; moved, it has one again; removed, it is gone.
     */
    public function test_placeless(): void {
        global $DB;
        $this->resetAfterTest();
        $carmen = $this->getDataGenerator()->create_user();
        $path = '/local/oksigeniamarandu/index.php';
        $id = notes::pin('local_oksigeniamarandu', 'loan.fine', 'Multa', $path, 'Siempre a cero.', (int)$carmen->id);
        $now = time();
        notes::seen([], [$id], $path, $now);
        $this->assertSame([], notes::placeless($now));
        $DB->set_field(notes::TABLE, 'timeseen', $now - 3 * DAYSECS, ['id' => $id]);
        $this->assertCount(1, notes::placeless($now));
        // Another page does not count.
        notes::seen([$id], [], '/other.php', $now);
        $this->assertCount(1, notes::placeless($now));
        notes::move([$id], 'loan.chip', 'Multa', $path);
        $this->assertSame([], notes::placeless($now));
        $this->assertSame('loan.chip', $DB->get_field(notes::TABLE, 'piece', ['id' => $id]));
        $this->assertSame(1, notes::remove([$id]));
        $this->assertSame(0, notes::count('local_oksigeniamarandu'));
    }

    /**
     * The service: a person reads the notes and votes; only whoever looks after the tool pins, moves and removes.
     */
    public function test_service(): void {
        $this->resetAfterTest();
        $person = $this->getDataGenerator()->create_user();
        $this->setUser($person);
        $out = \local_oksigeniamarandu\external\notes::execute(
            'local_oksigeniamarandu',
            'get',
            json_encode(['url' => 'https://www.example.com/moodle/local/oksigeniamarandu/index.php'])
        );
        $this->assertSame(['notes' => [], 'keeper' => false], json_decode($out['json'], true));
        $out = \local_oksigeniamarandu\external\notes::execute(
            'local_oksigeniamarandu',
            'help',
            json_encode(['name' => '', 'label' => 'Renovar'])
        );
        $this->assertSame('text:Renovar', json_decode($out['json'], true)['key']);
        $this->expectException(\required_capability_exception::class);
        \local_oksigeniamarandu\external\notes::execute(
            'local_oksigeniamarandu',
            'pin',
            json_encode(['name' => 'a.b', 'label' => 'A', 'url' => '/x', 'text' => 'Nota'])
        );
    }

    /**
     * The service counts a vote once a person and piece, and only on a help they were shown; a page tells only of the
     * notes it was given, each once.
     */
    public function test_service_once(): void {
        global $DB;
        $this->resetAfterTest();
        $c = 'local_oksigeniamarandu';
        $url = 'https://www.example.com/moodle/local/oksigeniamarandu/index.php';
        $path = notes::path($url);
        $note = notes::pin($c, 'loan.renew', 'Renovar', $path, 'Renueva por quince días.', (int)get_admin()->id);
        $other = notes::pin($c, 'loan.return', 'Devolver', '/otra.php', 'En el mostrador.', (int)get_admin()->id);
        $person = $this->getDataGenerator()->create_user();
        $this->setUser($person);
        $call = function (string $action, array $data) use ($c) {
            return json_decode(\local_oksigeniamarandu\external\notes::execute($c, $action, json_encode($data))['json'], true);
        };
        // A vote on a piece whose help was not asked for: not counted.
        $this->assertFalse($call('vote', ['name' => 'loan.invented', 'clear' => false])['counted']);
        $this->assertSame(0, $DB->count_records(notes::HELP));
        $call('help', ['name' => 'loan.renew', 'label' => 'Renovar']);
        $this->assertTrue($call('vote', ['name' => 'loan.renew', 'clear' => false])['counted']);
        $this->assertFalse($call('vote', ['name' => 'loan.renew', 'clear' => false])['counted']);
        $this->assertSame(1, notes::missed($c, 'loan.renew'));

        // Before the page was given its notes, it tells of none; then of its own, once.
        $call('seen', ['url' => $url, 'missing' => [$note, $other]]);
        $this->assertNull($DB->get_field(notes::TABLE, 'timemissed', ['id' => $note]));
        $call('get', ['url' => $url]);
        $call('seen', ['url' => $url, 'missing' => [$note, $other]]);
        $this->assertGreaterThan(0, (int)$DB->get_field(notes::TABLE, 'timemissed', ['id' => $note]));
        $this->assertNull($DB->get_field(notes::TABLE, 'timemissed', ['id' => $other]));
    }
}
