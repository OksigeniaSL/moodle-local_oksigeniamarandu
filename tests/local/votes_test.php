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
 * The anonymous votes of the groups: each person gets a link that votes once, and nothing in the database ties a ballot
 * to anybody.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\votes
 */
final class votes_test extends \advanced_testcase {
    /** @var cloud_api The client that keeps what it would send. */
    private $api;

    /**
     * A site with WhatsApp and a client in place of Meta.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->lang = 'en';
        set_config('phonenumberid', '1110000000', 'local_oksigeniamarandu');
        set_config('accesstoken', \core\encryption::encrypt('fake'), 'local_oksigeniamarandu');
        set_config('wabaid', '2220000000', 'local_oksigeniamarandu');
        $this->api = new class ('1110000000', 'fake-token') extends cloud_api {
            /** @var array What was sent. */
            public $sent = [];

            /** @var array Numbers Meta does not take. */
            public $refuse = [];

            /**
             * Keeps a template message, or refuses it.
             *
             * @param string $to Number.
             * @param string $template Name.
             * @param string $language Language.
             * @param array $components Values.
             * @return string
             */
            public function send_template(string $to, string $template, string $language, array $components = []): string {
                if (in_array($to, $this->refuse, true)) {
                    throw new api_exception('error:unexpected', null, 131026);
                }
                $this->sent[] = ['to' => $to, 'template' => $template, 'components' => $components];
                return 'wamid.V' . count($this->sent);
            }
        };
        votes::set_api($this->api);
    }

    /**
     * Back to the client of the site.
     */
    protected function tearDown(): void {
        votes::set_api(null);
        parent::tearDown();
    }

    /**
     * A group with three people.
     *
     * @return int The group.
     */
    private function group(): int {
        $groupid = votes::save_group('Board');
        votes::add_member($groupid, 'Ana', '+34 600 000 001');
        votes::add_member($groupid, 'Luis', '+34 600 000 002');
        votes::add_member($groupid, 'Marta', '+34 600 000 003');
        return $groupid;
    }

    /**
     * The key each number got in its ballot.
     *
     * @return array Key by number.
     */
    private function keys(): array {
        $keys = [];
        foreach ($this->api->sent as $sent) {
            if ($sent['template'] === 'vote_invite') {
                $keys[$sent['to']] = $sent['components'][1]['parameters'][0]['text'];
            }
        }
        return $keys;
    }

    /**
     * Opening sends one ballot to each person, with a key of their own that the site never keeps.
     */
    public function test_open_sends_a_ballot_to_each_person(): void {
        global $DB;
        $groupid = $this->group();
        $result = votes::open($groupid, 'Do we approve the budget?', votes::default_options(), time() + DAYSECS, 2);
        $this->assertSame(3, $result['sent']);
        $keys = $this->keys();
        $this->assertCount(3, array_unique($keys));
        $this->assertSame(['Board', 'Do we approve the budget?'], array_slice(array_column(
            $this->api->sent[0]['components'][0]['parameters'],
            'text'
        ), 0, 2));
        $stored = $DB->get_records('local_oksigeniamarandu_vkey', ['pollid' => $result['id']]);
        $this->assertCount(3, $stored);
        foreach ($stored as $row) {
            $this->assertNotContains($row->keyhash, $keys);
            $this->assertContains($row->keyhash, array_map([votes::class, 'key_hash'], $keys));
        }
        $this->assertSame(3, (int)$DB->get_field('local_oksigeniamarandu_vpoll', 'electorate', ['id' => $result['id']]));
    }

    /**
     * A link votes once; the ballot keeps neither the person nor the hash of their link, nor the time.
     */
    public function test_a_link_votes_once_and_the_ballot_says_nothing_of_who(): void {
        global $DB;
        $poll = votes::open($this->group(), 'Q?', votes::default_options(), time() + DAYSECS, 2);
        $key = $this->keys()['34600000001'];
        $this->assertSame('open', votes::view($key)['state']);
        $this->assertFalse(votes::view($key)['voted']);
        $this->assertSame('invalid', votes::cast($key, 7));
        $this->assertSame('ok', votes::cast($key, 1));
        $this->assertSame('already', votes::cast($key, 0));
        $this->assertTrue(votes::view($key)['voted']);
        $this->assertSame(1, votes::ballots($poll['id']));

        $columns = array_keys($DB->get_columns('local_oksigeniamarandu_vballot'));
        sort($columns);
        $this->assertSame(['choice', 'id', 'nullifier', 'pollid'], $columns);
        $ballot = $DB->get_record('local_oksigeniamarandu_vballot', ['pollid' => $poll['id']]);
        $hashes = $DB->get_fieldset_select('local_oksigeniamarandu_vkey', 'keyhash', 'pollid = ?', [$poll['id']]);
        $this->assertNotContains($ballot->nullifier, $hashes);
        // Nothing next to the person changed when they voted.
        $this->assertSame(['id', 'keyhash', 'memberid', 'pollid'], (function () use ($DB) {
            $c = array_keys($DB->get_columns('local_oksigeniamarandu_vkey'));
            sort($c);
            return $c;
        })());
    }

    /**
     * A link that is not one, or of a vote whose time is up, shows nothing and does not vote.
     */
    public function test_wrong_or_late_links_do_nothing(): void {
        global $DB;
        $poll = votes::open($this->group(), 'Q?', votes::default_options(), time() + DAYSECS, 2);
        $this->assertNull(votes::view('not-a-key'));
        $this->assertSame('closed', votes::cast('AAAAAAAAAAAAAAAAAAAAAA', 0));
        $key = $this->keys()['34600000002'];
        $DB->set_field('local_oksigeniamarandu_vpoll', 'timeclose', time() - 1, ['id' => $poll['id']]);
        $this->assertSame('closing', votes::view($key)['state']);
        $this->assertSame('closed', votes::cast($key, 0));
    }

    /**
     * Closing keeps only the totals, removes the hashes and the ballots, and sends the result to everybody.
     */
    public function test_close_keeps_only_the_totals_and_sends_the_result(): void {
        global $DB;
        $poll = votes::open($this->group(), 'Q?', votes::default_options(), time() + DAYSECS, 2);
        $keys = array_values($this->keys());
        votes::cast($keys[0], 0);
        votes::cast($keys[1], 0);
        $this->api->sent = [];
        $this->assertTrue(votes::close($poll['id']));
        $this->assertFalse(votes::close($poll['id']));
        $row = $DB->get_record('local_oksigeniamarandu_vpoll', ['id' => $poll['id']]);
        $this->assertSame('closed', $row->status);
        $this->assertSame([2, 0, 0], json_decode($row->results, true));
        $this->assertSame(2, (int)$row->voted);
        $this->assertGreaterThan(0, (int)$row->resultsent);
        // The ballots go; the hashes of the links stay without anybody, so that each link shows the result.
        $this->assertSame(0, $DB->count_records('local_oksigeniamarandu_vballot', ['pollid' => $poll['id']]));
        $this->assertSame(3, $DB->count_records('local_oksigeniamarandu_vkey', ['pollid' => $poll['id'], 'memberid' => 0]));
        $this->assertCount(3, $this->api->sent);
        $values = array_column($this->api->sent[0]['components'][0]['parameters'], 'text');
        $this->assertSame(['Board', 'Q?', 'For: 2, Against: 0, Abstain: 0', '2', '3'], $values);
        $this->assertSame('vote_outcome', $this->api->sent[0]['template']);
        $seen = votes::view($keys[2]);
        $this->assertSame('closed', $seen['state']);
        $this->assertSame([['label' => 'For', 'n' => 2, 'width' => 100], ['label' => 'Against', 'n' => 0, 'width' => 0],
            ['label' => 'Abstain', 'n' => 0, 'width' => 0]], $seen['rows']);
        $this->assertSame('2 of 3 voted', $seen['participation']);
        $this->assertSame('closed', votes::cast($keys[2], 0));
    }

    /**
     * A vote closes on its own once everybody with a ballot voted, or when its time is up.
     */
    public function test_close_due_when_everybody_voted_or_time_is_up(): void {
        global $DB;
        $groupid = $this->group();
        $first = votes::open($groupid, 'First?', votes::default_options(), time() + DAYSECS, 2);
        foreach ($this->keys() as $key) {
            votes::cast($key, 2);
        }
        $this->api->sent = [];
        $second = votes::open($groupid, 'Second?', ['Yes', 'No'], time() + DAYSECS, 2);
        votes::close_due();
        $this->assertSame('closed', $DB->get_field('local_oksigeniamarandu_vpoll', 'status', ['id' => $first['id']]));
        $this->assertSame('open', $DB->get_field('local_oksigeniamarandu_vpoll', 'status', ['id' => $second['id']]));
        $DB->set_field('local_oksigeniamarandu_vpoll', 'timeclose', time() - 1, ['id' => $second['id']]);
        votes::close_due();
        $this->assertSame('closed', $DB->get_field('local_oksigeniamarandu_vpoll', 'status', ['id' => $second['id']]));
        $this->assertSame([0, 0], json_decode($DB->get_field(
            'local_oksigeniamarandu_vpoll',
            'results',
            ['id' => $second['id']]
        ), true));
    }

    /**
     * A vote that waits for its time does not close when everybody voted.
     */
    public function test_a_vote_can_wait_for_its_time(): void {
        global $DB;
        $poll = votes::open($this->group(), 'Q?', ['Yes', 'No'], time() + DAYSECS, 2, false);
        foreach ($this->keys() as $key) {
            votes::cast($key, 1);
        }
        votes::close_due();
        $this->assertSame('open', $DB->get_field('local_oksigeniamarandu_vpoll', 'status', ['id' => $poll['id']]));
        $DB->set_field('local_oksigeniamarandu_vpoll', 'timeclose', time() - 1, ['id' => $poll['id']]);
        votes::close_due();
        $this->assertSame([0, 3], json_decode($DB->get_field(
            'local_oksigeniamarandu_vpoll',
            'results',
            ['id' => $poll['id']]
        ), true));
    }

    /**
     * A ballot Meta does not take leaves no key; the person can get one later, but never a second one.
     */
    public function test_a_refused_ballot_can_be_sent_again_once(): void {
        global $DB;
        $groupid = $this->group();
        $this->api->refuse = ['34600000003'];
        $poll = votes::open($groupid, 'Q?', votes::default_options(), time() + DAYSECS, 2);
        $this->assertSame(2, $poll['sent']);
        $this->assertSame('Marta', $poll['unsent'][0]['name']);
        $row = $DB->get_record('local_oksigeniamarandu_vpoll', ['id' => $poll['id']]);
        $missing = votes::without_ballot($row);
        $this->assertCount(1, $missing);
        $this->api->refuse = [];
        $member = reset($missing);
        $this->assertTrue(votes::send_missing($poll['id'], (int)$member->id));
        $this->assertFalse(votes::send_missing($poll['id'], (int)$member->id));
        $this->assertSame(3, (int)$DB->get_field('local_oksigeniamarandu_vpoll', 'electorate', ['id' => $poll['id']]));
    }

    /**
     * Without a question, two options, people or a sensible closing time, nothing opens; if no ballot leaves, neither.
     */
    public function test_what_does_not_open(): void {
        global $DB;
        $groupid = $this->group();
        foreach (
            [['', ['Yes', 'No'], DAYSECS], ['Q?', ['Yes', ' yes '], DAYSECS], ['Q?', ['Yes', 'No'], 60],
                ['Q?', ['Yes', 'No'], 40 * DAYSECS]] as [$question, $options, $in]
        ) {
            try {
                votes::open($groupid, $question, $options, time() + $in, 2);
                $this->fail('It opened.');
            } catch (\moodle_exception $e) {
                $this->assertStringStartsWith('votes:', $e->errorcode);
            }
        }
        $this->api->refuse = ['34600000001', '34600000002', '34600000003'];
        try {
            votes::open($groupid, 'Q?', ['Yes', 'No'], time() + DAYSECS, 2);
            $this->fail('It opened.');
        } catch (\moodle_exception $e) {
            $this->assertSame('votes:nonesent', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records('local_oksigeniamarandu_vpoll'));
        $this->assertSame(0, $DB->count_records('local_oksigeniamarandu_vkey'));
    }

    /**
     * Whoever is marked in a group opens its votes; whoever sets up the groups opens them all.
     */
    public function test_who_opens(): void {
        $groupid = $this->group();
        $other = votes::save_group('Staff');
        $user = $this->getDataGenerator()->create_user(['phone2' => '+34 600 000 009']);
        $memberid = votes::add_user($groupid, (int)$user->id);
        $this->assertFalse(votes::can_open($groupid, (int)$user->id));
        votes::set_canopen($memberid, true);
        $this->assertTrue(votes::can_open($groupid, (int)$user->id));
        $this->assertFalse(votes::can_open($other, (int)$user->id));
        $this->setAdminUser();
        $this->assertTrue(votes::can_open($other));
        $nophone = $this->getDataGenerator()->create_user(['phone1' => '', 'phone2' => '']);
        $this->expectException(\moodle_exception::class);
        votes::add_user($groupid, (int)$nophone->id);
    }
}
