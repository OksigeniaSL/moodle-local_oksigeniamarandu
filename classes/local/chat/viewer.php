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

namespace local_oksigeniamarandu\local\chat;

use local_oksigeniamarandu\local\names;

/**
 * A person of the team at the page of the conversations: their user of Moodle, the person of Chatwoot with the same
 * email, their departments and what they see. The administrators of the account of Chatwoot and whoever has the
 * capability to see everything see every conversation; the rest, those of their departments and those they have.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class viewer {
    /** The table of what each person read. */
    public const SEEN = 'local_oksigeniamarandu_convseen';

    /** @var int The user of Moodle. */
    public $userid;

    /** @var string What to call them: the name they go by, or their first name (names::call()). */
    public $firstname;

    /** @var array The person of Chatwoot: id, name, email and role. */
    public $agent;

    /** @var bool Whether they see every conversation. */
    public $seesall;

    /** @var int[] Their departments. */
    public $teams;

    /** @var bool Whether they only look: whoever sees everything without being a person of the account. */
    public $readonly;

    /** @var array|null The reminders this person waits for, once read. */
    protected $reminders = null;

    /** @var array|null What goes out later, by conversation, once read. */
    protected $scheduled = null;

    /**
     * The person.
     *
     * @param int $userid The user of Moodle.
     * @param string $firstname What to call them.
     * @param array $agent The person of Chatwoot.
     * @param bool $seesall Whether they see everything.
     * @param int[] $teams Their departments.
     * @param bool $readonly Whether they only look.
     */
    public function __construct(
        int $userid,
        string $firstname,
        array $agent,
        bool $seesall,
        array $teams,
        bool $readonly = false
    ) {
        $this->readonly = $readonly;
        $this->userid = $userid;
        $this->firstname = $firstname;
        $this->agent = $agent;
        $this->seesall = $seesall;
        $this->teams = array_values(array_map('intval', $teams));
    }

    /**
     * The person a user of Moodle is at the conversations, if they are one.
     *
     * @param \stdClass|null $user The user; the current one if null.
     * @return self|null Null if they cannot use the conversations or are not a person of the account; whoever sees
     *                   everything without being one only looks.
     */
    public static function for_user(?\stdClass $user = null): ?self {
        global $USER;
        $user = $user ?? $USER;
        if (empty($user->id) || isguestuser($user) || !chatwoot::is_configured()) {
            return null;
        }
        $context = \context_system::instance();
        if (!has_capability('local/oksigeniamarandu:chat', $context, $user)) {
            return null;
        }
        $agent = directory::agent_by_email((string)$user->email);
        if ($agent && !self::only_one_with((string)$user->email)) {
            // A person of the account is one user of Moodle: where several accounts share the email, none of them is.
            $agent = null;
        }
        $seesall = has_capability('local/oksigeniamarandu:chatall', $context, $user);
        if (!$agent) {
            if (!$seesall) {
                return null;
            }
            $agent = ['id' => 0, 'name' => fullname($user), 'email' => '', 'role' => ''];
            return new self((int)$user->id, names::call($user), $agent, true, [], true);
        }
        $seesall = $seesall || $agent['role'] === 'administrator';
        return new self((int)$user->id, names::call($user), $agent, $seesall, directory::teams_of($agent['id']));
    }

    /**
     * Whether only one active user of Moodle has an email.
     *
     * @param string $email The email.
     * @return bool
     */
    private static function only_one_with(string $email): bool {
        global $DB;
        if (trim($email) === '') {
            return false;
        }
        return $DB->count_records_select('user', 'deleted = 0 AND suspended = 0 AND ' .
            $DB->sql_equal('email', ':email', false), ['email' => $email]) === 1;
    }

    /**
     * The condition of the conversations this person sees, on the table with the alias c. What is with the bot of
     * the menu (pending) is not in the lists.
     *
     * @return array [sql, params].
     */
    public function where(): array {
        global $DB;
        $sql = "c.status <> 'pending'";
        $params = [];
        if ($this->seesall) {
            return [$sql, $params];
        }
        // What was resolved without a department (a history brought from the phone, say) is the history of a family:
        // everyone of the team sees it.
        // Who it was passed to does not count: passing it assigns it, and when it moves on, it is no longer theirs.
        $or = "c.assigneeid = :meagent OR (c.teamid = 0 AND c.status = 'resolved')";
        $params = ['meagent' => $this->agent['id']];
        if ($this->teams) {
            [$in, $inparams] = $DB->get_in_or_equal($this->teams, SQL_PARAMS_NAMED, 'myteam');
            $or .= " OR c.teamid $in";
            $params += $inparams;
        }
        return ["$sql AND ($or)", $params];
    }

    /**
     * Whether this person sees a conversation.
     *
     * @param \stdClass $row Its row.
     * @return bool
     */
    public function sees(\stdClass $row): bool {
        if ($row->status === 'pending') {
            return false;
        }
        return $this->seesall || (int)$row->assigneeid === $this->agent['id']
            || in_array((int)$row->teamid, $this->teams) || (!(int)$row->teamid && $row->status === 'resolved');
    }

    /**
     * When this person last read each conversation.
     *
     * @param int[] $ids The conversations; all if empty.
     * @return array By conversation.
     */
    public function seen(array $ids = []): array {
        global $DB;
        $params = ['userid' => $this->userid];
        $sql = 'userid = :userid';
        if ($ids) {
            [$in, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            $sql .= " AND convid $in";
            $params += $inparams;
        }
        return $DB->get_records_select_menu(self::SEEN, $sql, $params, '', 'convid, timeseen');
    }

    /**
     * Notes that this person read a conversation now.
     *
     * @param int $id The conversation.
     */
    public function read(int $id): void {
        global $DB;
        $row = $DB->get_record(self::SEEN, ['userid' => $this->userid, 'convid' => $id]);
        if ($row) {
            $DB->set_field(self::SEEN, 'timeseen', time(), ['id' => $row->id]);
        } else {
            $DB->insert_record(self::SEEN, (object)['userid' => $this->userid, 'convid' => $id, 'timeseen' => time()]);
        }
    }

    /**
     * A conversation for the page.
     *
     * @param \stdClass $row Its row.
     * @param array $seen When this person read each conversation.
     * @param int $now The time.
     * @return array As the contract of the page says.
     */
    public function export(\stdClass $row, array $seen, int $now): array {
        $assignee = null;
        if ($row->assigneeid) {
            $agent = directory::agent((int)$row->assigneeid);
            $name = $agent ? $agent['name'] : '';
            $assignee = ['agentid' => (int)$row->assigneeid, 'name' => $name, 'firstname' => (string)strtok($name, ' '),
                'me' => $this->agent['id'] && (int)$row->assigneeid === $this->agent['id']];
        }
        $passed = null;
        $tome = $this->agent['id'] && (int)$row->passedto === $this->agent['id'];
        $tomyteam = !$row->passedto && in_array((int)$row->passedteam, $this->teams);
        if ($row->passedat && $row->passedby != $this->userid && ($tome || $tomyteam)) {
            $by = \core_user::get_user((int)$row->passedby);
            $passed = ['by' => names::call($by ?: null), 'at' => (int)$row->passedat, 'toteam' => !$tome];
        }
        // Who it is: the marks of the team, and a family if the records have the number, whatever else it is.
        $marks = marks::parse((string)$row->kind);
        $line = '';
        $rings = [];
        $family = $row->phone !== '' ? family::of_phone((string)$row->phone) : null;
        if ($family && empty($family['verified'])) {
            // A number that someone only typed in the family file is not that family in the lists: the card of the
            // contact says «it may be» when it is opened.
            $family = null;
        }
        if ($family && !in_array('family', $marks, true)) {
            $marks[] = 'family';
        }
        $kind = marks::face($marks, (string)($row->kindface ?? ''), (bool)$family);
        if ($family) {
            $line = $family['line'];
            foreach ($family['children'] as $child) {
                if ($child['stage'] && $child['stage']['color'] !== '') {
                    $rings[] = ['color' => $child['stage']['color'], 'dark' => $child['stage']['dark'], 'dashed' => false,
                        'name' => $child['name']];
                }
            }
        }
        $open = $row->status !== 'resolved';
        $later = $row->status === 'snoozed';
        $replyuntil = $row->lastincoming ? (int)$row->lastincoming + DAYSECS : 0;
        $remind = $this->reminders()[(int)$row->cwid] ?? null;
        // The last message of the team did not arrive: when, and why in words the team can act on.
        $failedat = (int)($row->failedat ?? 0);
        $failure = $failedat ? message::failure((string)($row->failerror ?? '')) : ['code' => 0, 'text' => ''];
        return [
            'id' => (int)$row->cwid,
            'status' => (string)$row->status,
            'section' => !$open ? 'resolved' : ($later ? 'later' : ($row->waitsince ? 'reply' : 'waiting')),
            'teamid' => (int)$row->teamid,
            'assignee' => $assignee,
            'contact' => ['id' => (int)$row->contactid, 'name' => (string)$row->name, 'phone' => (string)$row->phone,
                'kind' => $kind, 'marks' => $marks, 'note' => (string)($row->kindnote ?? ''), 'line' => $line, 'rings' => $rings],
            'preview' => ['text' => (string)$row->preview, 'kind' => (string)$row->previewkind,
                'incoming' => $row->previewkind === 'incoming', 'private' => $row->previewkind === 'note',
                'at' => (int)$row->previewat],
            'waitsince' => $open && !$later ? (int)$row->waitsince : 0,
            'lastincoming' => (int)$row->lastincoming,
            'canreply' => $replyuntil > $now,
            'replyuntil' => $replyuntil,
            'unread' => $open && $row->lastincoming > (int)($seen[$row->cwid] ?? 0),
            'passed' => $passed,
            'lastactivity' => (int)$row->lastactivity,
            'rev' => (int)$row->timemodified,
            'remind' => $remind,
            'scheduled' => $this->scheduled()[(int)$row->cwid] ?? [],
            'failedat' => $failedat,
            'failcode' => $failure['code'],
            'failreason' => $failure['text'],
        ];
    }

    /**
     * The reminders this person waits for, by conversation (read once).
     *
     * @return array
     */
    public function reminders(): array {
        if ($this->reminders === null) {
            $this->reminders = $this->userid ? reminders::of_user($this->userid) : [];
        }
        return $this->reminders;
    }

    /**
     * What goes out later, by conversation (read once).
     *
     * @return array
     */
    public function scheduled(): array {
        if ($this->scheduled === null) {
            $this->scheduled = scheduled::by_conversation($this->userid);
        }
        return $this->scheduled;
    }

    /**
     * Forgets what goes out later, after it changes.
     */
    public function forget_scheduled(): void {
        $this->scheduled = null;
    }

    /**
     * Forgets the reminders read, after one changes.
     */
    public function forget_reminders(): void {
        $this->reminders = null;
    }

    /**
     * How many conversations wait in each tray this person has: theirs, those nobody has in their departments, and
     * each department they see.
     *
     * @return array mine, unassigned and teams, as the contract of the page says.
     */
    public function inboxes(): array {
        global $DB;
        [$where, $params] = $this->where();
        $rows = $DB->get_records_sql("SELECT c.id, c.teamid, c.assigneeid, c.waitsince
                                        FROM {" . mirror::TABLE . "} c
                                       WHERE $where AND c.status <> 'resolved' AND c.status <> 'snoozed'", $params);
        $teams = directory::teams();
        $counts = [];
        $mine = ['reply' => 0, 'total' => 0];
        $unassigned = ['reply' => 0, 'total' => 0];
        foreach ($rows as $row) {
            $teamid = (int)$row->teamid;
            $counts[$teamid] = $counts[$teamid] ?? ['reply' => 0, 'unassigned' => 0, 'total' => 0];
            $counts[$teamid]['total']++;
            $counts[$teamid]['reply'] += $row->waitsince ? 1 : 0;
            if ($this->agent['id'] && (int)$row->assigneeid === $this->agent['id']) {
                $mine['total']++;
                $mine['reply'] += $row->waitsince ? 1 : 0;
            }
            if (!$row->assigneeid) {
                $counts[$teamid]['unassigned']++;
                // Those nobody has: in their departments; for whoever has none, in all of them.
                if (!$this->teams || in_array($teamid, $this->teams)) {
                    $unassigned['total']++;
                    $unassigned['reply'] += $row->waitsince ? 1 : 0;
                }
            }
        }
        $list = [];
        foreach ($teams as $id => $team) {
            $ismine = in_array($id, $this->teams);
            if (!$this->seesall && !$ismine && empty($counts[$id])) {
                continue;
            }
            $count = $counts[$id] ?? ['reply' => 0, 'unassigned' => 0, 'total' => 0];
            $list[] = ['id' => $id, 'name' => $team['name'], 'mine' => $ismine, 'internal' => $team['internal']] + $count;
        }
        return ['mine' => $mine, 'unassigned' => $unassigned, 'teams' => $list];
    }
}
