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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../fixtures/scope_tool.php');
require_once(__DIR__ . '/../fixtures/scope_tool_lib.php');

/**
 * A site that several centres share: each centre has its own notes, help learnt from answers, doubts and ideas, and
 * only its people receive them; the tool says the centre of each page.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\proposals
 * @covers     \local_oksigeniamarandu\local\notes
 */
final class scope_test extends \advanced_testcase {
    /** @var string The tool. */
    private const TOOL = 'local_oksigeniamarandu';

    /** @var \stdClass The librarian of the first centre. */
    private $ana;

    /** @var \stdClass The librarian of the second centre. */
    private $bruno;

    /**
     * Two centres, each with its pages and its librarian.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        scope_tool::forget();
        $this->ana = $this->getDataGenerator()->create_user(['firstname' => 'Ana']);
        $this->bruno = $this->getDataGenerator()->create_user(['firstname' => 'Bruno']);
        scope_tool::$pages = ['library=1' => 'cat:1', 'library=2' => 'cat:2'];
        scope_tool::$people = ['cat:1' => [(int)$this->ana->id], 'cat:2' => [(int)$this->bruno->id]];
    }

    /**
     * The tool behaves again as one without scopes.
     */
    protected function tearDown(): void {
        scope_tool::forget();
        parent::tearDown();
    }

    /**
     * A doubt or an idea on a page of a centre, as the page sends it.
     *
     * @param int $userid
     * @param int $library
     * @param string $kind
     * @param string $text
     * @return int
     */
    private function send(int $userid, int $library, string $kind, string $text): int {
        return proposals::save(
            $userid,
            self::TOOL,
            'Mostrador',
            'https://www.example.com/moodle/local/oksigeniamarandu/desk.php?library=' . $library,
            $text,
            '',
            $kind,
            '',
            0,
            json_encode([['name' => 'desk.renew', 'text' => 'Renovar', 'css' => 'button', 'tag' => 'button']])
        );
    }

    /**
     * Each suggestion keeps the centre of its page; each centre's people read their own, and whoever reads them all, all.
     */
    public function test_who_reads(): void {
        global $DB;
        $reader = $this->getDataGenerator()->create_user();
        $one = $this->send((int)$reader->id, 1, 'doubt', '¿Renovar cambia la fecha?');
        $two = $this->send((int)$reader->id, 2, 'doubt', '¿Cuántas veces se renueva?');
        $site = proposals::save((int)$reader->id, self::TOOL, '', 'https://www.example.com/moodle/x.php', 'Una idea', '');
        $this->assertSame('cat:1', $DB->get_field(proposals::TABLE, 'scope', ['id' => $one]));
        $this->assertSame('cat:2', $DB->get_field(proposals::TABLE, 'scope', ['id' => $two]));
        $this->assertNull($DB->get_field(proposals::TABLE, 'scope', ['id' => $site]));

        $this->assertSame([(int)$this->ana->id], array_map(fn($u) => (int)$u->id, proposals::people('cat:1', self::TOOL)));
        // A scope without people of its own: those of the whole site.
        $admin = (int)get_admin()->id;
        $this->assertSame([$admin], array_map(fn($u) => (int)$u->id, proposals::people('cat:9', self::TOOL)));
        $this->assertTrue(proposals::can_read((int)$this->ana->id, 'cat:1', self::TOOL));
        $this->assertFalse(proposals::can_read((int)$this->ana->id, 'cat:2', self::TOOL));
        $this->assertFalse(proposals::can_read((int)$this->ana->id));
        $this->assertTrue(proposals::can_read($admin, 'cat:2', self::TOOL));
        $this->assertTrue(proposals::can_read_id((int)$this->ana->id, $one));
        $this->assertFalse(proposals::can_read_id((int)$this->ana->id, $two));
        $this->assertSame([[self::TOOL, 'cat:1']], proposals::scopes((int)$this->ana->id));
        $this->assertNull(proposals::scopes($admin));
        $this->assertSame([], proposals::scopes((int)$reader->id));

        // The doubts of each centre, apart.
        $groups = notes::groups(time(), proposals::scopes((int)$this->ana->id));
        $this->assertCount(1, $groups);
        $this->assertSame('cat:1', $groups[0]['scope']);
        $this->assertCount(2, notes::groups(time()));
    }

    /**
     * An answer that becomes the help of a piece, and a note of a centre: only on the pages of that centre.
     */
    public function test_notes_and_help_stay_in_their_centre(): void {
        $reader = $this->getDataGenerator()->create_user();
        $one = $this->send((int)$reader->id, 1, 'doubt', '¿Renovar cambia la fecha?');
        $two = $this->send((int)$reader->id, 2, 'doubt', '¿Renovar cambia la fecha?');
        $sink = $this->redirectMessages();
        // One answer is for one piece in one place: the doubt of the other centre waits.
        $noteid = notes::answer([$one, $two], 'Amplía la fecha 15 días.', true, true, (int)$this->ana->id);
        $this->assertGreaterThan(0, $noteid);
        $left = notes::groups(time());
        $this->assertCount(1, $left);
        $this->assertSame('cat:2', $left[0]['scope']);
        $this->assertSame('Amplía la fecha 15 días.', notes::help(self::TOOL, 'desk.renew', 'cat:1')['text']);
        $this->assertNull(notes::help(self::TOOL, 'desk.renew', 'cat:2'));
        $this->assertNull(notes::help(self::TOOL, 'desk.renew'));

        $path = '/local/oksigeniamarandu/desk.php';
        $other = $this->getDataGenerator()->create_user();
        $this->assertCount(1, notes::for_page(self::TOOL, $path, (int)$other->id, false, null, 'cat:1'));
        $this->assertCount(0, notes::for_page(self::TOOL, $path, (int)$other->id, false, null, 'cat:2'));
        $this->assertCount(0, notes::for_page(self::TOOL, $path, (int)$other->id, false));

        $pin = notes::pin(self::TOOL, 'desk.lend', 'Prestar', $path, 'Hasta tres libros.', (int)$this->bruno->id, 'cat:2');
        $this->assertSame([$pin], notes::within([$pin, $noteid], self::TOOL, 'cat:2'));
        $this->assertSame([], notes::within([$pin], self::TOOL, 'cat:1'));
        $this->assertCount(1, notes::for_page(self::TOOL, $path, (int)$other->id, false, null, 'cat:2'));

        // «No me aclara», counted in its centre.
        notes::vote(self::TOOL, 'desk.renew', false, 'cat:1');
        $this->assertSame(1, notes::missed(self::TOOL, 'desk.renew', 'cat:1'));
        $this->assertSame(0, notes::missed(self::TOOL, 'desk.renew', 'cat:2'));
        $sink->close();
    }

    /**
     * The help of the tool itself, in the words of the centre of the page.
     */
    public function test_tool_help_gets_the_scope(): void {
        scope_tool::$helps = true;
        $help = notes::help(self::TOOL, 'desk.lend', 'cat:7');
        $this->assertSame('Presta un libro en cat:7.', $help['text']);
        $this->assertSame('/help.php?library=cat:7', $help['steps']);
        $this->assertFalse($help['own']);
        $this->assertSame('Presta un libro en cat:8.', notes::help(self::TOOL, 'desk.lend', 'cat:8')['text']);
    }

    /**
     * The ideas of the day: each centre's people get those of their centre, in one notice.
     */
    public function test_digest_by_centre(): void {
        $reader = $this->getDataGenerator()->create_user();
        $this->send((int)$reader->id, 1, 'idea', 'Un botón para renovar todo');
        $this->send((int)$reader->id, 1, 'idea', 'Ver la portada del libro');
        $this->send((int)$reader->id, 2, 'idea', 'Avisar del retraso por la mañana');
        $sink = $this->redirectMessages();
        $this->assertSame(3, proposals::digest(time()));
        $by = [];
        foreach ($sink->get_messages() as $message) {
            $by[(int)$message->useridto][] = $message->fullmessage;
        }
        $this->assertCount(2, $by);
        $this->assertCount(1, $by[(int)$this->ana->id]);
        $this->assertStringContainsString('Ver la portada del libro', $by[(int)$this->ana->id][0]);
        $this->assertStringNotContainsString('retraso', $by[(int)$this->ana->id][0]);
        $this->assertStringContainsString('retraso', $by[(int)$this->bruno->id][0]);
        $sink->close();
    }

    /**
     * A tool without scopes: everything as before.
     */
    public function test_without_scopes(): void {
        global $DB;
        scope_tool::forget();
        $reader = $this->getDataGenerator()->create_user();
        $id = $this->send((int)$reader->id, 1, 'doubt', '¿Renovar?');
        $this->assertNull($DB->get_field(proposals::TABLE, 'scope', ['id' => $id]));
        $this->assertNull(proposals::scopes((int)get_admin()->id));
        $this->assertSame('', proposals::scope(self::TOOL, (int)$reader->id, 'https://www.example.com/moodle/desk.php'));
        $this->assertSame('', proposals::scope('core', (int)$reader->id, 'https://www.example.com/moodle/desk.php?library=1'));
        $this->assertSame('cat:1', proposals::clean_scope(" cat:1\n"));
        $this->assertSame('cat1', proposals::clean_scope('cat 1;'));
    }
}
