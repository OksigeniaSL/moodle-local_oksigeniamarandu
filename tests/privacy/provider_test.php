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

namespace local_oksigeniamarandu\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_oksigeniamarandu\api;
use local_oksigeniamarandu\local\consent;

/**
 * Tests of the privacy provider. Numbers are made up.
 *
 * @package    local_oksigeniamarandu
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\privacy\provider
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /**
     * A user with a number that joined, linked to them.
     *
     * @param string $phone Digits with the country code.
     * @return \stdClass The user.
     */
    private function user_with_number(string $phone): \stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $code = api::invite('core', 0, $user->id);
        consent::optin_from_message($phone, $code, 'wamid.FAKE');
        $this->assertTrue($DB->record_exists(consent::LINKS, ['code' => $code, 'userid' => $user->id]));
        return $user;
    }

    /**
     * The tables, the answers and the conversations among them, WhatsApp, Telegram, Chatwoot, the other address of the
     * webhook, the choices of the person on the conversations (backgrounds, tour, sound, desktop), their reminders, the
     * mails, the ways out of them, Mailjet and the receiver of the suggestions of Oksigenia are declared.
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new \core_privacy\local\metadata\collection('local_oksigeniamarandu'))
            ->get_collection();
        $names = array_map(function ($item) {
            return $item->get_name();
        }, $items);
        $this->assertEqualsCanonicalizing(
            [consent::CONTACTS, consent::LINKS, consent::LOG, 'local_oksigeniamarandu_queue',
            'local_oksigeniamarandu_answer', 'local_oksigeniamarandu_outin', 'local_oksigeniamarandu_post',
            'local_oksigeniamarandu_wapost', 'telegram',
            'local_oksigeniamarandu_proposal',
            'whatsapp', 'forward',
            'local_oksigeniamarandu_conv', 'local_oksigeniamarandu_convseen', 'local_oksigeniamarandu_convmsg', 'chatwoot',
            'local_oksigeniamarandu_chatbackgrounds', 'local_oksigeniamarandu_hist', 'local_oksigeniamarandu_chattour',
            'local_oksigeniamarandu_chatsound', 'local_oksigeniamarandu_chatdesktop', 'local_oksigeniamarandu_convrem',
            'local_oksigeniamarandu_convsched', 'local_oksigeniamarandu_joinask', 'local_oksigeniamarandu_waid',
            'local_oksigeniamarandu_chatfavs', 'local_oksigeniamarandu_board', 'local_oksigeniamarandu_boardto', consent::OPTOUTS,
            'local_oksigeniamarandu_bulk', 'local_oksigeniamarandu_teamconv', 'local_oksigeniamarandu_teammsg',
            'local_oksigeniamarandu_teamread', 'local_oksigeniamarandu_mail', 'local_oksigeniamarandu_mailbad',
            'local_oksigeniamarandu_mailout', 'mailjet', 'proposalreceiver', 'local_oksigeniamarandu_note',
            'local_oksigeniamarandu_help', 'local_oksigeniamarandu_vmember', 'local_oksigeniamarandu_vpoll',
            'local_oksigeniamarandu_mailin'],
            $names
        );
    }

    /**
     * The answers of a person to the mails of a tool, matched to their account or from its address, are among their data;
     * deleted, they go with their attachments.
     */
    public function test_answers(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['email' => 'Ana@Example.com']);
        $now = time();
        $row = fn(array $more) => $DB->insert_record(\local_oksigeniamarandu\local\mail\inbox::TABLE, (object)($more + [
            'component' => 'local_oksigeniamarandu', 'subject' => 'Re: El comedor', 'body' => 'Se queda.', 'fresh' => 'Se queda.',
            'auto' => 0, 'timesent' => $now, 'timecreated' => $now]));
        $mine = $row(['email' => 'ana@example.com']);
        $matched = $row(['email' => 'otra@example.com', 'userid' => $user->id]);
        $other = $row(['email' => 'luis@example.com']);
        get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id,
            'component' => 'local_oksigeniamarandu', 'filearea' => \local_oksigeniamarandu\local\mail\inbox::FILES,
            'itemid' => $mine, 'filepath' => '/', 'filename' => 'justificante.pdf'], '%PDF');
        $contexts = array_map('intval', provider::get_contexts_for_userid((int)$user->id)->get_contextids());
        $this->assertContains((int)\context_system::instance()->id, $contexts);
        provider::delete_user((int)$user->id);
        $this->assertFalse($DB->record_exists(\local_oksigeniamarandu\local\mail\inbox::TABLE, ['id' => $mine]));
        $this->assertFalse($DB->record_exists(\local_oksigeniamarandu\local\mail\inbox::TABLE, ['id' => $matched]));
        $this->assertTrue($DB->record_exists(\local_oksigeniamarandu\local\mail\inbox::TABLE, ['id' => $other]));
        $this->assertSame([], \local_oksigeniamarandu\local\mail\inbox::files('local_oksigeniamarandu', $mine));
    }

    /**
     * Whoever reviewed a post of the channel has it among their data; deleted, the post stays without them.
     */
    public function test_reviewer(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $id = $DB->insert_record('local_oksigeniamarandu_post', (object)['component' => 'local_example', 'kind' => 'open_day',
            'sourcekey' => '', 'content' => '{"title":"Jornada"}', 'status' => 'ready', 'token' => 'abcdefghij',
            'timeplanned' => 1, 'decidedby' => $user->id, 'timedecided' => 1, 'timecreated' => 1, 'timemodified' => 1]);
        $system = \context_system::instance();
        $this->assertEquals([$system->id], provider::get_contexts_for_userid($user->id)->get_contextids());
        provider::delete_data_for_user(new \core_privacy\local\request\approved_contextlist(
            $user,
            'local_oksigeniamarandu',
            [$system->id]
        ));
        $this->assertNull($DB->get_field('local_oksigeniamarandu_post', 'decidedby', ['id' => $id]));
    }

    /**
     * Only users with a linked number have data, in the system context, and it can be exported.
     */
    public function test_contexts_users_and_export(): void {
        $this->resetAfterTest();
        $user = $this->user_with_number('34600000001');
        $other = $this->getDataGenerator()->create_user();
        $system = \context_system::instance();

        $this->assertEquals([$system->id], provider::get_contexts_for_userid($user->id)->get_contextids());
        $this->assertSame([], provider::get_contexts_for_userid($other->id)->get_contextids());

        $userlist = new userlist($system, 'local_oksigeniamarandu');
        provider::get_users_in_context($userlist);
        $this->assertSame([(int)$user->id], array_map('intval', $userlist->get_userids()));

        provider::export_user_data(new approved_contextlist($user, 'local_oksigeniamarandu', [$system->id]));
        $data = writer::with_context($system)->get_data([get_string('pluginname', 'local_oksigeniamarandu')]);
        $this->assertSame('+34600000001', $data->numbers[0]->phone);
        $this->assertSame('active', $data->numbers[0]->status);
    }

    /**
     * Deleting a user deletes their link and the number, with its notices and answers, unless another link still uses it.
     */
    public function test_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $system = \context_system::instance();
        $user = $this->user_with_number('34600000001');
        $kept = $this->user_with_number('34600000002');
        $family = api::invite('local_oksigeniameals', 42);
        consent::optin_from_message('34600000002', $family, 'wamid.FAKE');
        $first = $DB->get_field(consent::CONTACTS, 'id', ['phone' => '34600000001']);
        \local_oksigeniamarandu\local\queue::add((int)$first, \local_oksigeniamarandu\local\notices::get(
            'local_oksigeniamarandu',
            'notification'
        ), ['Colegio Ejemplo', 'Reunión'], null, false, DAYSECS);
        // An answer of that number to a question.
        $DB->insert_record(\local_oksigeniamarandu\local\answers::TABLE, (object)['queueid' => 1, 'contactid' => $first,
            'component' => 'local_example', 'notice' => 'question', 'ref' => 'r1', 'choice' => 'yes', 'channel' => 'whatsapp',
            'messageid' => 'wamid.A', 'timeanswered' => time(), 'timecreated' => time()]);

        provider::delete_data_for_user(new approved_contextlist($user, 'local_oksigeniamarandu', [$system->id]));
        $this->assertFalse($DB->record_exists(consent::CONTACTS, ['phone' => '34600000001']));
        $this->assertFalse($DB->record_exists(consent::LINKS, ['userid' => $user->id]));
        $this->assertFalse($DB->record_exists(consent::LOG, ['contactid' => $first]));
        $this->assertFalse($DB->record_exists('local_oksigeniamarandu_queue', ['contactid' => $first]));
        $this->assertFalse($DB->record_exists(\local_oksigeniamarandu\local\answers::TABLE, ['contactid' => $first]));

        provider::delete_data_for_users(new approved_userlist($system, 'local_oksigeniamarandu', [$kept->id]));
        $this->assertFalse($DB->record_exists(consent::LINKS, ['userid' => $kept->id]));
        $this->assertTrue($DB->record_exists(consent::CONTACTS, ['phone' => '34600000002']));

        $last = $this->user_with_number('34600000003');
        provider::delete_data_for_all_users_in_context($system);
        $this->assertFalse($DB->record_exists(consent::LINKS, ['userid' => $last->id]));
        $this->assertFalse($DB->record_exists(consent::CONTACTS, ['phone' => '34600000003']));
    }
}
