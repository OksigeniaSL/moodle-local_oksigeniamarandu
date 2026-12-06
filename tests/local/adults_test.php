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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../fixtures/listening_plugin.php');
require_once(__DIR__ . '/../fixtures/listening_plugin_lib.php');

/**
 * A notice to some adults of the family records, such as those of a child with no account: by what stands for each,
 * and what became of it for each.
 *
 * @package    local_oksigeniamarandu
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\api
 */
#[\PHPUnit\Framework\Attributes\CoversClass(api::class)]
final class adults_test extends \advanced_testcase {
    /** The plugin. */
    private const PLUGIN = 'local_oksigeniamarandu';

    /**
     * A site with WhatsApp and Telegram, the family records and a plugin with a notice; or the test is skipped.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        if (!class_exists('\local_oksigeniafamily\api')) {
            $this->markTestSkipped('local_oksigeniafamily is not installed');
        }
        $this->resetAfterTest();
        $this->redirectMessages();
        $this->redirectEmails();
        $CFG->lang = 'en';
        listening_plugin::forget();
        notices::declare_for_tests([self::PLUGIN => [
            'act_invitation' => ['examples' => ['Sala Luna', 'jueves']],
        ]]);
        foreach (['whatsapp', 'telegram'] as $channel) {
            notices::set(self::PLUGIN . '/act_invitation', $channel, true);
        }
        foreach (['phonenumberid' => '1110000000', 'wabaid' => '2220000000', 'telegrambot' => 'test_bot'] as $name => $value) {
            set_config($name, $value, self::PLUGIN);
        }
        set_config('accesstoken', \core\encryption::encrypt('fake'), self::PLUGIN);
        set_config('telegramtoken', \core\encryption::encrypt('99:fake'), self::PLUGIN);
        set_config('capfamily', 0, self::PLUGIN);
        set_config('quietfrom', '', self::PLUGIN);
        set_config('quietdays', '', self::PLUGIN);
    }

    /**
     * The tests forget their notices.
     */
    protected function tearDown(): void {
        notices::declare_for_tests([]);
        listening_plugin::forget();
        parent::tearDown();
    }

    /**
     * An adult of the records, in a family of their own.
     *
     * @param string $phone The adult's number, in E.164.
     * @return int The adult.
     */
    private function adult(string $phone): int {
        $familyid = \local_oksigeniafamily\api::create_family('csv');
        return \local_oksigeniafamily\api::add_adult($familyid, ['firstname' => 'Pablo', 'phone' => $phone,
            'phoneverified' => true]);
    }

    /**
     * Each list of channels in order, to compare.
     *
     * @param array $reach By adult, its channels.
     * @return array
     */
    private function sorted(array $reach): array {
        foreach ($reach as &$channels) {
            sort($channels);
        }
        return $reach;
    }

    /**
     * Whether the notice would reach each adult, by which channels, without sending anything.
     */
    public function test_reach(): void {
        global $DB;
        $joined = $this->adult('+34600000001');
        $quiet = $this->adult('+34600000002');
        $this->assertSame([$joined => [], $quiet => []], api::adults_reach(self::PLUGIN, 'act_invitation', [$joined, $quiet]));

        consent::optin_from_message('34600000001', null, 'wamid.A');
        consent::optin_from_message('tg:555', api::invite(family::COMPONENT, $joined), 'join');
        $this->assertSame(
            [$joined => ['telegram', 'whatsapp'], $quiet => []],
            $this->sorted(api::adults_reach(self::PLUGIN, 'act_invitation', [$joined, $quiet, $joined, 0]))
        );
        $this->assertSame(0, $DB->count_records(queue::TABLE));

        // The notice off for a channel, a no to the plugin, a notice that is not declared, the records switched off.
        notices::set(self::PLUGIN . '/act_invitation', 'telegram', false);
        $this->assertSame([$joined => ['whatsapp']], api::adults_reach(self::PLUGIN, 'act_invitation', [$joined]));
        $contact = $DB->get_record(consent::CONTACTS, ['phone' => '34600000001']);
        consent::set_optout($contact, self::PLUGIN, true, 'test');
        $this->assertSame([$joined => []], api::adults_reach(self::PLUGIN, 'act_invitation', [$joined]));
        consent::set_optout($contact, self::PLUGIN, false, 'test');
        $this->assertSame([$joined => []], api::adults_reach(self::PLUGIN, 'nothing', [$joined]));
        set_config('usefamily', '0', self::PLUGIN);
        $this->assertSame([$joined => []], api::adults_reach(self::PLUGIN, 'act_invitation', [$joined]));
    }

    /**
     * The notice goes to each adult by what stands for them, once a number that stands for two, with the adult as its
     * item: the plugin hears of it for each adult, and can take it back.
     */
    public function test_notify(): void {
        global $DB;
        $first = $this->adult('+34600000001');
        $quiet = $this->adult('+34600000002');
        $second = $this->adult('+34600000003');
        consent::optin_from_message('34600000001', null, 'wamid.A');
        consent::optin_from_message('tg:555', api::invite(family::COMPONENT, $first), 'join');
        // The same number stands for the second adult too, as for two parents who share a phone.
        $number = (int)$DB->get_field(consent::CONTACTS, 'id', ['phone' => '34600000001']);
        $DB->insert_record(consent::LINKS, (object)['contactid' => $number, 'component' => family::COMPONENT, 'area' => '',
            'itemid' => $second, 'code' => 'ADULTSTEST01', 'bynumber' => 1, 'timeclaimed' => time(), 'timecreated' => time()]);

        $reach = api::notify_adults(self::PLUGIN, 'act_invitation', ['Sala Luna', 'jueves'], null, [$first, $quiet, $second]);
        $this->assertSame(
            [$first => ['telegram', 'whatsapp'], $quiet => [], $second => ['whatsapp']],
            $this->sorted($reach)
        );
        $rows = $DB->get_records(queue::TABLE, null, 'id ASC');
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(
                [self::PLUGIN, $first, api::ADULTS, 'queued'],
                [$row->component, (int)$row->itemid, $row->area, $row->status]
            );
        }

        $this->assertSame(2, api::notices_cancel(self::PLUGIN, $first, [], api::ADULTS));
        $heard = listening_plugin::$heard;
        sort($heard);
        $this->assertSame([
            ['act_invitation', $first, 'telegram', 'cancelled', 'cancelled'],
            ['act_invitation', $first, 'whatsapp', 'cancelled', 'cancelled'],
        ], $heard);

        // A notice that is not declared is a mistake of the plugin.
        $this->expectException(\coding_exception::class);
        api::notify_adults(self::PLUGIN, 'nothing', [], null, [$first]);
    }
}
