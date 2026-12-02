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

use local_oksigeniamarandu\local\chat\starter;

/**
 * Anonymous votes of small groups by WhatsApp: a board, a council, a staff meeting. Each person gets a link of their own
 * that votes once, from the mobile, without an account.
 *
 * Nobody can tell what anybody voted, not even with the database in hand:
 * - the link is a random key that only the WhatsApp message carries; the site keeps only hash «key|…» of it, next to
 *   whom it went (vkey), and it goes after the # of the address, which the browser never sends to the web server, so it
 *   is not in its logs either;
 * - the ballot (vballot) keeps another hash, «ballot|…», which the first cannot give, and the option: no person, no time;
 * - who voted is not written anywhere: the participation is the number of ballots;
 * - on closing, only the totals stay: the ballots go, and the hashes of the links stay without anybody, so that each
 *   link shows the result.
 * What no web vote can stop is someone who changes the code of the server while the vote is open.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class votes {
    /** @var string The component. */
    private const COMPONENT = 'local_oksigeniamarandu';

    /** Options a vote has at most. */
    public const MAX_OPTIONS = 6;

    /** People a group has at most: the ballots go out while the page that opens the vote waits. */
    public const MAX_MEMBERS = 60;

    /** The shortest time a vote stays open, in seconds. */
    public const MIN_OPEN = 300;

    /** The longest time a vote stays open, in seconds. */
    public const MAX_OPEN = 30 * DAYSECS;

    /** @var cloud_api|null The client the tests put in place of Meta. */
    private static $api = null;

    /**
     * Puts a client in place of Meta, for the tests.
     *
     * @param cloud_api|null $api The client, or null to go back to the site's.
     */
    public static function set_api(?cloud_api $api): void {
        self::$api = $api;
    }

    /**
     * The client that sends the ballots and the results: the number chosen for the votes (votephoneid), or the one of the
     * site, with the token of the account.
     *
     * @return cloud_api
     * @throws api_exception If WhatsApp is not connected.
     */
    public static function api(): cloud_api {
        if (self::$api) {
            return self::$api;
        }
        $site = cloud_api::from_config();
        $phoneid = (string)get_config(self::COMPONENT, 'votephoneid');
        if ($phoneid === '') {
            return $site;
        }
        $config = get_config(self::COMPONENT);
        return new cloud_api(
            $phoneid,
            \core\encryption::decrypt($config->accesstoken),
            empty($config->graphversion) ? cloud_api::DEFAULT_GRAPH_VERSION : $config->graphversion
        );
    }

    /**
     * The hash the site keeps of a link, next to whom it went.
     *
     * @param string $key The key of the link.
     * @return string
     */
    public static function key_hash(string $key): string {
        return hash('sha256', 'key|' . $key);
    }

    /**
     * The hash a ballot keeps of the link that cast it: it stops a second vote, and the other hash cannot give it.
     *
     * @param string $key The key of the link.
     * @return string
     */
    public static function nullifier(string $key): string {
        return hash('sha256', 'ballot|' . $key);
    }

    /**
     * A new key: 128 random bits, written with letters, digits, - and _ (22 characters).
     *
     * @return string
     */
    private static function new_key(): string {
        return rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }

    /**
     * Whether the person sets up the groups and opens and closes any vote.
     *
     * @param int|null $userid The person, the current one if null.
     * @return bool
     */
    public static function can_manage(?int $userid = null): bool {
        return has_capability('local/oksigeniamarandu:votes', \context_system::instance(), $userid);
    }

    /**
     * The groups where the person opens votes: all of them for whoever sets them up, and for the others, those where
     * they are marked to open.
     *
     * @param int|null $userid The person, the current one if null.
     * @return array Records of the groups, by id, in the order of their names.
     */
    public static function groups_for(?int $userid = null): array {
        global $DB, $USER;
        $userid = $userid ?? (int)$USER->id;
        if (self::can_manage($userid)) {
            return $DB->get_records('local_oksigeniamarandu_vgroup', null, 'name ASC');
        }
        if (!$userid || isguestuser($userid)) {
            return [];
        }
        $sql = "SELECT g.*
                  FROM {local_oksigeniamarandu_vgroup} g
                 WHERE EXISTS (SELECT 1
                                 FROM {local_oksigeniamarandu_vmember} m
                                WHERE m.groupid = g.id AND m.userid = :userid AND m.canopen = 1)
              ORDER BY g.name ASC";
        return $DB->get_records_sql($sql, ['userid' => $userid]);
    }

    /**
     * Whether the person opens and closes the votes of a group.
     *
     * @param int $groupid The group.
     * @param int|null $userid The person, the current one if null.
     * @return bool
     */
    public static function can_open(int $groupid, ?int $userid = null): bool {
        return array_key_exists($groupid, self::groups_for($userid));
    }

    /**
     * Whether the person sees the page of the votes at all.
     *
     * @param int|null $userid The person, the current one if null.
     * @return bool
     */
    public static function can_see(?int $userid = null): bool {
        return self::can_manage($userid) || (bool)self::groups_for($userid);
    }

    /**
     * Creates a group or changes its name.
     *
     * @param string $name Its name.
     * @param int $id The group, 0 for a new one.
     * @return int Its id.
     */
    public static function save_group(string $name, int $id = 0): int {
        global $DB;
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if ($name === '') {
            throw new \invalid_parameter_exception('name');
        }
        $name = \core_text::substr($name, 0, 120);
        if ($id) {
            $DB->set_field('local_oksigeniamarandu_vgroup', 'name', $name, ['id' => $id]);
            return $id;
        }
        return (int)$DB->insert_record('local_oksigeniamarandu_vgroup', (object)['name' => $name, 'timecreated' => time()]);
    }

    /**
     * Removes a group with its people. Not while one of its votes is open.
     *
     * @param int $id The group.
     * @return bool Whether it went.
     */
    public static function delete_group(int $id): bool {
        global $DB;
        if ($DB->record_exists('local_oksigeniamarandu_vpoll', ['groupid' => $id, 'status' => 'open'])) {
            return false;
        }
        $DB->delete_records('local_oksigeniamarandu_vmember', ['groupid' => $id]);
        $pollids = $DB->get_fieldset_select('local_oksigeniamarandu_vpoll', 'id', 'groupid = ?', [$id]);
        if ($pollids) {
            $DB->delete_records_list('local_oksigeniamarandu_vkey', 'pollid', $pollids);
        }
        $DB->delete_records('local_oksigeniamarandu_vpoll', ['groupid' => $id]);
        $DB->delete_records('local_oksigeniamarandu_vgroup', ['id' => $id]);
        return true;
    }

    /**
     * The people of a group, in the order of their names.
     *
     * @param int $groupid The group.
     * @return array Records by id.
     */
    public static function members(int $groupid): array {
        global $DB;
        return $DB->get_records('local_oksigeniamarandu_vmember', ['groupid' => $groupid], 'name ASC, id ASC');
    }

    /**
     * Adds a person to a group, or brings their details up to date if their number is already in it.
     *
     * @param int $groupid The group.
     * @param string $name Their name.
     * @param string $phone Their mobile, as they type it (with or without the country code of the organisation).
     * @param int $userid Their account, 0 without one.
     * @return int The id of the person in the group.
     * @throws \moodle_exception badphone if the number cannot be one; toomany if the group is full.
     */
    public static function add_member(int $groupid, string $name, string $phone, int $userid = 0): int {
        global $DB;
        $number = starter::number($phone);
        if ($number === null) {
            throw new \moodle_exception('votes:badphone', self::COMPONENT);
        }
        $name = \core_text::substr(trim(preg_replace('/\s+/u', ' ', $name)), 0, 120);
        if ($name === '') {
            throw new \invalid_parameter_exception('name');
        }
        $old = $DB->get_record('local_oksigeniamarandu_vmember', ['groupid' => $groupid, 'phone' => $number]);
        if ($old) {
            $DB->update_record('local_oksigeniamarandu_vmember', (object)['id' => $old->id, 'name' => $name,
                'userid' => $userid ?: (int)$old->userid]);
            return (int)$old->id;
        }
        if ($DB->count_records('local_oksigeniamarandu_vmember', ['groupid' => $groupid]) >= self::MAX_MEMBERS) {
            throw new \moodle_exception('votes:toomany', self::COMPONENT, '', self::MAX_MEMBERS);
        }
        return (int)$DB->insert_record('local_oksigeniamarandu_vmember', (object)['groupid' => $groupid, 'name' => $name,
            'phone' => $number, 'userid' => $userid, 'canopen' => 0, 'timecreated' => time()]);
    }

    /**
     * Adds a person from their account: their name and the mobile of their profile.
     *
     * @param int $groupid The group.
     * @param int $userid The account.
     * @return int The id of the person in the group.
     * @throws \moodle_exception nophone if the profile has no mobile that can be one.
     */
    public static function add_user(int $groupid, int $userid): int {
        $user = \core_user::get_user($userid, '*', MUST_EXIST);
        foreach ([$user->phone2, $user->phone1] as $phone) {
            if (trim((string)$phone) !== '' && starter::number((string)$phone) !== null) {
                return self::add_member($groupid, fullname($user), (string)$phone, $userid);
            }
        }
        throw new \moodle_exception('votes:nophone', self::COMPONENT, '', fullname($user));
    }

    /**
     * Removes a person from their group.
     *
     * @param int $memberid The person in the group.
     */
    public static function remove_member(int $memberid): void {
        global $DB;
        $DB->delete_records('local_oksigeniamarandu_vmember', ['id' => $memberid]);
    }

    /**
     * Lets a person with an account open the votes of their group, or stops it.
     *
     * @param int $memberid The person in the group.
     * @param bool $on Whether they open them.
     */
    public static function set_canopen(int $memberid, bool $on): void {
        global $DB;
        $DB->set_field('local_oksigeniamarandu_vmember', 'canopen', $on ? 1 : 0, ['id' => $memberid]);
    }

    /**
     * The people who look for an account to add: name, address or username.
     *
     * @param string $query What they typed.
     * @return array Up to eight accounts: id, name, mail and whether their profile has a mobile.
     */
    public static function find_users(string $query): array {
        global $DB;
        $query = trim($query);
        if (\core_text::strlen($query) < 2) {
            return [];
        }
        $like = '%' . $DB->sql_like_escape($query) . '%';
        $fullname = $DB->sql_fullname('firstname', 'lastname');
        $sql = "SELECT id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename, email,
                       phone1, phone2
                  FROM {user}
                 WHERE deleted = 0 AND suspended = 0 AND id > 1
                       AND (" . $DB->sql_like($fullname, ':q1', false, false) . "
                            OR " . $DB->sql_like('email', ':q2', false, false) . "
                            OR " . $DB->sql_like('username', ':q3', false, false) . ")
              ORDER BY lastname, firstname";
        $out = [];
        foreach ($DB->get_records_sql($sql, ['q1' => $like, 'q2' => $like, 'q3' => $like], 0, 8) as $user) {
            $phone = false;
            foreach ([$user->phone2, $user->phone1] as $raw) {
                $phone = $phone || (trim((string)$raw) !== '' && starter::number((string)$raw) !== null);
            }
            $out[] = ['id' => (int)$user->id, 'name' => fullname($user), 'email' => $user->email, 'phone' => $phone];
        }
        return $out;
    }

    /**
     * The options of a new vote, cleaned: without empty ones or repeated ones.
     *
     * @param array $options What was typed.
     * @return array
     */
    public static function clean_options(array $options): array {
        $out = [];
        foreach ($options as $option) {
            $option = \core_text::substr(trim(preg_replace('/\s+/u', ' ', (string)$option)), 0, 60);
            if ($option !== '' && !in_array(\core_text::strtolower($option), array_map('core_text::strtolower', $out), true)) {
                $out[] = $option;
            }
        }
        return array_slice($out, 0, self::MAX_OPTIONS);
    }

    /**
     * The options a vote has unless whoever opens it says otherwise: for, against, abstain.
     *
     * @return array
     */
    public static function default_options(): array {
        return [
            get_string('votes:optfor', self::COMPONENT),
            get_string('votes:optagainst', self::COMPONENT),
            get_string('votes:optabstain', self::COMPONENT),
        ];
    }

    /**
     * Opens a vote and sends each person of the group their ballot by WhatsApp, while it waits. The key of each link
     * exists only in memory and in the message: the site keeps its hash.
     *
     * @param int $groupid The group.
     * @param string $question The question.
     * @param array $options The options, two at least.
     * @param int $timeclose When it closes.
     * @param int $openedby The account that opens it.
     * @param bool $early Whether it closes, with its result, as soon as everybody with a ballot voted; if not, it waits for
     *                    its time.
     * @return array id, sent and unsent (names of the people Meta did not take, with the reason).
     * @throws \moodle_exception If something of the vote is not right, or no ballot left.
     */
    public static function open(
        int $groupid,
        string $question,
        array $options,
        int $timeclose,
        int $openedby,
        bool $early = true
    ): array {
        global $DB;
        $question = \core_text::substr(trim(preg_replace('/\s+/u', ' ', $question)), 0, 500);
        $options = self::clean_options($options);
        $group = $DB->get_record('local_oksigeniamarandu_vgroup', ['id' => $groupid], '*', MUST_EXIST);
        if ($question === '') {
            throw new \moodle_exception('votes:noquestion', self::COMPONENT);
        }
        if (count($options) < 2) {
            throw new \moodle_exception('votes:twooptions', self::COMPONENT);
        }
        if ($timeclose < time() + self::MIN_OPEN || $timeclose > time() + self::MAX_OPEN) {
            throw new \moodle_exception('votes:badclose', self::COMPONENT);
        }
        $members = self::members($groupid);
        if (!$members) {
            throw new \moodle_exception('votes:nomembers', self::COMPONENT);
        }
        $api = self::api();
        $pollid = (int)$DB->insert_record('local_oksigeniamarandu_vpoll', (object)['groupid' => $groupid,
            'question' => $question, 'options' => json_encode($options), 'timeclose' => $timeclose,
            'openedby' => $openedby, 'status' => 'open', 'electorate' => 0, 'unsent' => 0, 'voted' => 0,
            'resultsent' => 0, 'timecreated' => time(), 'timeclosed' => 0, 'early' => $early ? 1 : 0]);
        $values = [self::param($group->name), self::param($question), self::param(self::when($timeclose))];
        $sent = 0;
        $unsent = [];
        foreach ($members as $member) {
            $key = self::new_key();
            $keyid = $DB->insert_record('local_oksigeniamarandu_vkey', (object)['pollid' => $pollid,
                'memberid' => $member->id, 'keyhash' => self::key_hash($key)]);
            try {
                $api->send_template($member->phone, self::template('open'), self::language(), [
                    ['type' => 'body', 'parameters' => array_map(fn($v) => ['type' => 'text', 'text' => $v], $values)],
                    ['type' => 'button', 'sub_type' => 'url', 'index' => '0',
                        'parameters' => [['type' => 'text', 'text' => $key]]],
                ]);
                $sent++;
            } catch (api_exception $e) {
                // Meta did not take it: that link never reached anybody, so it goes, and the person can get another.
                $DB->delete_records('local_oksigeniamarandu_vkey', ['id' => $keyid]);
                $unsent[] = ['name' => $member->name, 'reason' => $e->getMessage()];
            }
            unset($key);
        }
        if (!$sent) {
            $DB->delete_records('local_oksigeniamarandu_vpoll', ['id' => $pollid]);
            throw new \moodle_exception('votes:nonesent', self::COMPONENT, '', $unsent[0]['reason'] ?? '');
        }
        $DB->update_record('local_oksigeniamarandu_vpoll', (object)['id' => $pollid, 'electorate' => $sent,
            'unsent' => count($unsent)]);
        return ['id' => $pollid, 'sent' => $sent, 'unsent' => $unsent];
    }

    /**
     * Sends a new ballot to a person of an open vote whose ballot Meta did not take, or who joined the group later.
     * Never to someone who already has one: they could vote twice.
     *
     * @param int $pollid The vote.
     * @param int $memberid The person in the group.
     * @return bool Whether it left.
     */
    public static function send_missing(int $pollid, int $memberid): bool {
        global $DB;
        $poll = $DB->get_record('local_oksigeniamarandu_vpoll', ['id' => $pollid, 'status' => 'open'], '*', MUST_EXIST);
        $member = $DB->get_record(
            'local_oksigeniamarandu_vmember',
            ['id' => $memberid, 'groupid' => $poll->groupid],
            '*',
            MUST_EXIST
        );
        if ($DB->record_exists('local_oksigeniamarandu_vkey', ['pollid' => $pollid, 'memberid' => $memberid])) {
            return false;
        }
        $group = $DB->get_record('local_oksigeniamarandu_vgroup', ['id' => $poll->groupid], '*', MUST_EXIST);
        $key = self::new_key();
        $keyid = $DB->insert_record('local_oksigeniamarandu_vkey', (object)['pollid' => $pollid,
            'memberid' => $memberid, 'keyhash' => self::key_hash($key)]);
        $values = [self::param($group->name), self::param($poll->question), self::param(self::when((int)$poll->timeclose))];
        try {
            self::api()->send_template($member->phone, self::template('open'), self::language(), [
                ['type' => 'body', 'parameters' => array_map(fn($v) => ['type' => 'text', 'text' => $v], $values)],
                ['type' => 'button', 'sub_type' => 'url', 'index' => '0',
                    'parameters' => [['type' => 'text', 'text' => $key]]],
            ]);
        } catch (api_exception $e) {
            $DB->delete_records('local_oksigeniamarandu_vkey', ['id' => $keyid]);
            return false;
        }
        $DB->update_record('local_oksigeniamarandu_vpoll', (object)['id' => $pollid,
            'electorate' => $DB->count_records('local_oksigeniamarandu_vkey', ['pollid' => $pollid]),
            'unsent' => max(0, (int)$poll->unsent - 1)]);
        return true;
    }

    /**
     * The people of the group of an open vote who have no ballot: Meta did not take theirs, or they joined later.
     *
     * @param \stdClass $poll The vote.
     * @return array Records of the people, by id.
     */
    public static function without_ballot(\stdClass $poll): array {
        global $DB;
        $sql = "SELECT m.*
                  FROM {local_oksigeniamarandu_vmember} m
                 WHERE m.groupid = :groupid
                       AND NOT EXISTS (SELECT 1 FROM {local_oksigeniamarandu_vkey} k
                                        WHERE k.pollid = :pollid AND k.memberid = m.id)
              ORDER BY m.name";
        return $DB->get_records_sql($sql, ['groupid' => $poll->groupid, 'pollid' => $poll->id]);
    }

    /**
     * What a link shows: its vote while it is open, with whether it already voted, and its totals once it closed. It
     * changes nothing: the programs that look at a link before the person does may open it too.
     *
     * @param string $key The key of the link.
     * @return array|null state (open, closing or closed), group and question; open adds options, closes and voted; closed
     *                    adds rows (label, n, width), participation and closedat. Null if the link is not one.
     */
    public static function view(string $key): ?array {
        global $DB;
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/', $key)) {
            return null;
        }
        $sql = "SELECT p.*
                  FROM {local_oksigeniamarandu_vkey} k
                  JOIN {local_oksigeniamarandu_vpoll} p ON p.id = k.pollid
                 WHERE k.keyhash = :hash";
        $poll = $DB->get_record_sql($sql, ['hash' => self::key_hash($key)]);
        if (!$poll) {
            return null;
        }
        $group = $DB->get_record('local_oksigeniamarandu_vgroup', ['id' => $poll->groupid]);
        $view = ['group' => $group ? (string)$group->name : '', 'question' => (string)$poll->question];
        if ($poll->status === 'closed') {
            return $view + ['state' => 'closed'] + self::outcome($poll);
        }
        if ((int)$poll->timeclose <= time()) {
            // Its time is up and the task closes it within a minute.
            return $view + ['state' => 'closing'];
        }
        return $view + [
            'state' => 'open',
            'options' => json_decode($poll->options, true) ?: [],
            'closes' => self::when((int)$poll->timeclose),
            'voted' => $DB->record_exists('local_oksigeniamarandu_vballot', ['nullifier' => self::nullifier($key)]),
        ];
    }

    /**
     * The totals of a closed vote, to be shown: each option with its votes and the width of its bar, how many voted, and
     * when it closed.
     *
     * @param \stdClass $poll The vote, closed.
     * @return array rows (label, n, width), participation and closedat.
     */
    public static function outcome(\stdClass $poll): array {
        $options = json_decode($poll->options, true) ?: [];
        $totals = json_decode((string)$poll->results, true) ?: [];
        $most = max(1, max($totals ?: [0]));
        $rows = [];
        foreach ($options as $i => $option) {
            $n = (int)($totals[$i] ?? 0);
            $rows[] = ['label' => $option, 'n' => $n, 'width' => (int)round(100 * $n / $most)];
        }
        return [
            'rows' => $rows,
            'participation' => get_string(
                'votes:participation',
                self::COMPONENT,
                (object)['voted' => (int)$poll->voted, 'total' => (int)$poll->electorate]
            ),
            'closedat' => get_string('votes:closedat', self::COMPONENT, self::when((int)$poll->timeclosed)),
        ];
    }

    /**
     * Casts the ballot of a link: once, while the vote is open. It writes the option and the second hash, nothing else.
     *
     * @param string $key The key of the link.
     * @param int $choice The option, counted from 0.
     * @return string ok, already (it voted before), closed (no vote open with that link) or invalid (no such option).
     */
    public static function cast(string $key, int $choice): string {
        global $DB;
        $poll = self::poll_of($key);
        if (!$poll) {
            return 'closed';
        }
        $options = json_decode($poll->options, true) ?: [];
        if ($choice < 0 || $choice >= count($options)) {
            return 'invalid';
        }
        $nullifier = self::nullifier($key);
        if ($DB->record_exists('local_oksigeniamarandu_vballot', ['nullifier' => $nullifier])) {
            return 'already';
        }
        try {
            $DB->insert_record('local_oksigeniamarandu_vballot', (object)['pollid' => $poll->id,
                'nullifier' => $nullifier, 'choice' => $choice]);
        } catch (\dml_write_exception $e) {
            // Two taps at once: the unique index let one in.
            return 'already';
        }
        return 'ok';
    }

    /**
     * The open vote of a link, still in time.
     *
     * @param string $key The key of the link.
     * @return \stdClass|null
     */
    private static function poll_of(string $key): ?\stdClass {
        global $DB;
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/', $key)) {
            return null;
        }
        $sql = "SELECT p.*
                  FROM {local_oksigeniamarandu_vkey} k
                  JOIN {local_oksigeniamarandu_vpoll} p ON p.id = k.pollid
                 WHERE k.keyhash = :hash AND p.status = 'open' AND p.timeclose > :now";
        $poll = $DB->get_record_sql($sql, ['hash' => self::key_hash($key), 'now' => time()]);
        return $poll ?: null;
    }

    /**
     * How many ballots an open vote has: its participation, without knowing whose they are.
     *
     * @param int $pollid The vote.
     * @return int
     */
    public static function ballots(int $pollid): int {
        global $DB;
        return $DB->count_records('local_oksigeniamarandu_vballot', ['pollid' => $pollid]);
    }

    /**
     * Closes the votes whose time is up, or where everybody with a ballot voted (unless the vote waits for its time), and
     * sends the result to the group.
     */
    public static function close_due(): void {
        global $DB;
        $sql = "SELECT p.*
                  FROM {local_oksigeniamarandu_vpoll} p
                 WHERE p.status = 'open'
                       AND (p.timeclose <= :now
                            OR (p.early = 1 AND p.electorate > 0 AND p.electorate <= (SELECT COUNT(1)
                                                                      FROM {local_oksigeniamarandu_vballot} b
                                                                     WHERE b.pollid = p.id)))";
        foreach ($DB->get_records_sql($sql, ['now' => time()]) as $poll) {
            self::close((int)$poll->id);
        }
        // A result that did not leave (WhatsApp down when it closed) leaves on the next pass.
        $pending = $DB->get_records_select('local_oksigeniamarandu_vpoll', "status = 'closed' AND resultsent = 0");
        foreach ($pending as $poll) {
            self::send_result($poll);
        }
    }

    /**
     * Closes a vote: counts the ballots, keeps only the totals, removes the ballots and leaves the hashes of the links
     * without anybody (each link then shows the result). Then the result goes to the group.
     *
     * @param int $pollid The vote.
     * @return bool Whether it closed now (false if it was closed already).
     */
    public static function close(int $pollid): bool {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $poll = $DB->get_record('local_oksigeniamarandu_vpoll', ['id' => $pollid]);
        if (!$poll || $poll->status !== 'open') {
            $transaction->allow_commit();
            return false;
        }
        $options = json_decode($poll->options, true) ?: [];
        $totals = array_fill(0, count($options), 0);
        $sql = "SELECT choice, COUNT(1) AS n
                  FROM {local_oksigeniamarandu_vballot}
                 WHERE pollid = :pollid
              GROUP BY choice";
        foreach ($DB->get_records_sql($sql, ['pollid' => $pollid]) as $row) {
            if (isset($totals[(int)$row->choice])) {
                $totals[(int)$row->choice] = (int)$row->n;
            }
        }
        $DB->delete_records('local_oksigeniamarandu_vballot', ['pollid' => $pollid]);
        // The hashes of the links stay without anybody next to them, so that each link shows the result.
        $DB->set_field('local_oksigeniamarandu_vkey', 'memberid', 0, ['pollid' => $pollid]);
        $DB->update_record('local_oksigeniamarandu_vpoll', (object)['id' => $pollid, 'status' => 'closed',
            'results' => json_encode($totals), 'voted' => array_sum($totals), 'timeclosed' => time()]);
        $transaction->allow_commit();
        self::send_result($DB->get_record('local_oksigeniamarandu_vpoll', ['id' => $pollid]));
        return true;
    }

    /**
     * Sends the result of a closed vote to every person of its group.
     *
     * @param \stdClass $poll The vote, closed.
     */
    private static function send_result(\stdClass $poll): void {
        global $DB;
        $group = $DB->get_record('local_oksigeniamarandu_vgroup', ['id' => $poll->groupid]);
        $members = $group ? self::members((int)$group->id) : [];
        try {
            $api = self::api();
        } catch (api_exception $e) {
            return;
        }
        $values = [self::param($group ? $group->name : ''), self::param($poll->question),
            self::param(self::totals_line($poll)), (string)(int)$poll->voted, (string)(int)$poll->electorate];
        $left = false;
        foreach ($members as $member) {
            try {
                $api->send_template($member->phone, self::template('result'), self::language(), [
                    ['type' => 'body', 'parameters' => array_map(fn($v) => ['type' => 'text', 'text' => $v], $values)],
                ]);
                $left = true;
            } catch (api_exception $e) {
                // One number that fails does not stop the others.
                $left = $left || $e->metacode !== null;
            }
        }
        if ($left || !$members) {
            $DB->set_field('local_oksigeniamarandu_vpoll', 'resultsent', time(), ['id' => $poll->id]);
        }
    }

    /**
     * The totals of a closed vote in one line: «For: 6, Against: 2, Abstain: 1».
     *
     * @param \stdClass $poll The vote, closed.
     * @return string
     */
    public static function totals_line(\stdClass $poll): string {
        $options = json_decode($poll->options, true) ?: [];
        $totals = json_decode((string)$poll->results, true) ?: [];
        $parts = [];
        foreach ($options as $i => $option) {
            $parts[] = $option . ': ' . (int)($totals[$i] ?? 0);
        }
        return implode(', ', $parts);
    }

    /**
     * A value for a template: Meta takes neither line breaks nor tabs nor runs of spaces in one.
     *
     * @param string $text The value.
     * @return string
     */
    private static function param(string $text): string {
        return \core_text::substr(trim(preg_replace('/\s+/u', ' ', $text)), 0, 900);
    }

    /**
     * When a vote closes, as the site writes a day and an hour, in the time zone of the site.
     *
     * @param int $time The moment.
     * @return string
     */
    public static function when(int $time): string {
        return userdate($time, get_string('strftimedaydatetime', 'langconfig'), \core_date::get_server_timezone());
    }

    /**
     * The name in Meta of a template of the votes.
     *
     * @param string $which open or result.
     * @return string
     */
    public static function template(string $which): string {
        $name = (string)get_config(self::COMPONENT, $which === 'open' ? 'votetplopen' : 'votetplresult');
        return $name !== '' ? $name : ($which === 'open' ? 'vote_invite' : 'vote_outcome');
    }

    /**
     * The language of the templates of the votes in Meta: the one set, or the one of the site.
     *
     * @return string Such as es or en.
     */
    public static function language(): string {
        global $CFG;
        $lang = (string)get_config(self::COMPONENT, 'votetpllang');
        return $lang !== '' ? $lang : substr((string)$CFG->lang, 0, 2);
    }

    /**
     * The two templates of the votes, in the shape Meta takes them, in the language of the site, with the address of the
     * ballots of this site. For cli/vote.php --create-templates.
     *
     * @return array open and result.
     */
    public static function template_payloads(): array {
        global $CFG;
        $base = $CFG->wwwroot . '/local/oksigeniamarandu/vote.php#';
        $lang = self::language();
        $example = [get_string('votes:exgroup', self::COMPONENT), get_string('votes:exquestion', self::COMPONENT),
            self::when(time() + 2 * DAYSECS)];
        return [
            'open' => ['name' => self::template('open'), 'language' => $lang, 'category' => 'UTILITY', 'components' => [
                ['type' => 'BODY', 'text' => get_string('votes:tplopen', self::COMPONENT),
                    'example' => ['body_text' => [$example]]],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL',
                    'text' => get_string('votes:tplbutton', self::COMPONENT), 'url' => $base . '{{1}}',
                    'example' => [$base . 'Q7rT2xVb9kLm4nPs8wYe3a']]]],
            ]],
            'result' => ['name' => self::template('result'), 'language' => $lang, 'category' => 'UTILITY', 'components' => [
                ['type' => 'BODY', 'text' => get_string('votes:tplresult', self::COMPONENT),
                    'example' => ['body_text' => [[$example[0], $example[1],
                        get_string('votes:extotals', self::COMPONENT), '9', '10']]]],
            ]],
        ];
    }

    /**
     * Adds «Votes» to the main navigation of whoever opens them.
     *
     * @param \core\hook\navigation\primary_extend $hook The hook.
     */
    public static function primary(\core\hook\navigation\primary_extend $hook): void {
        global $USER;
        if (during_initial_install() || empty($USER->id) || isguestuser()) {
            return;
        }
        if (!self::can_see()) {
            return;
        }
        $hook->get_primaryview()->add(
            get_string('votes:title', self::COMPONENT),
            new \moodle_url('/local/oksigeniamarandu/votes.php'),
            \navigation_node::TYPE_CUSTOM,
            null,
            'local_oksigeniamarandu_votes'
        );
    }
}
