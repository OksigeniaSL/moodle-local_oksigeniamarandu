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

/**
 * The votes of the groups: open one (each person gets their ballot by WhatsApp), see how many voted and close it, and
 * the results. Whoever sets up the groups also chooses their people and who opens votes.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_oksigeniamarandu\local\cloud_api;
use local_oksigeniamarandu\local\votes;

require_login(null, false);
$component = 'local_oksigeniamarandu';
$baseurl = new moodle_url('/local/oksigeniamarandu/votes.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_url($baseurl);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('votes:title', $component));
$PAGE->set_heading(get_string('votes:title', $component));
$manage = votes::can_manage();
if (!$manage && !votes::can_see()) {
    throw new required_capability_exception(context_system::instance(), 'local/oksigeniamarandu:votes', 'nopermissions', '');
}

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    $message = '';
    $type = \core\output\notification::NOTIFY_SUCCESS;
    $groupid = optional_param('groupid', 0, PARAM_INT);
    try {
        if ($action === 'open' && votes::can_open($groupid)) {
            $when = optional_param('closes', '', PARAM_RAW_TRIMMED);
            $date = DateTime::createFromFormat('Y-m-d\TH:i', $when, core_date::get_user_timezone_object());
            $result = votes::open(
                $groupid,
                optional_param('question', '', PARAM_TEXT),
                optional_param_array('options', [], PARAM_TEXT),
                $date ? $date->getTimestamp() : 0,
                (int)$USER->id
            );
            $message = get_string('votes:opened', $component, $result['sent']);
            if ($result['unsent']) {
                $message .= ' ' . get_string('votes:unsent', $component, implode(', ', array_column($result['unsent'], 'name')));
                $type = \core\output\notification::NOTIFY_WARNING;
            }
        } else if ($action === 'closenow' || $action === 'sendmissing') {
            $poll = $DB->get_record(
                'local_oksigeniamarandu_vpoll',
                ['id' => required_param('pollid', PARAM_INT)],
                '*',
                MUST_EXIST
            );
            if (votes::can_open((int)$poll->groupid)) {
                if ($action === 'closenow') {
                    votes::close((int)$poll->id);
                } else {
                    $memberid = required_param('memberid', PARAM_INT);
                    $member = $DB->get_record('local_oksigeniamarandu_vmember', ['id' => $memberid], '*', MUST_EXIST);
                    if (votes::send_missing((int)$poll->id, $memberid)) {
                        $message = get_string('votes:sentmissing', $component, $member->name);
                    }
                }
            }
        } else if ($manage) {
            if ($action === 'creategroup') {
                $groupid = votes::save_group(required_param('name', PARAM_TEXT));
            } else if ($action === 'rename') {
                votes::save_group(required_param('name', PARAM_TEXT), $groupid);
            } else if ($action === 'deletegroup') {
                votes::delete_group($groupid);
                $groupid = 0;
            } else if ($action === 'addperson') {
                votes::add_member($groupid, required_param('name', PARAM_TEXT), required_param('phone', PARAM_TEXT));
            } else if ($action === 'adduser') {
                votes::add_user($groupid, required_param('userid', PARAM_INT));
            } else if ($action === 'removeperson') {
                votes::remove_member(required_param('memberid', PARAM_INT));
            } else if ($action === 'canopen') {
                votes::set_canopen(required_param('memberid', PARAM_INT), (bool)optional_param('on', 0, PARAM_INT));
            }
        }
    } catch (moodle_exception $e) {
        $message = $e->getMessage();
        $type = \core\output\notification::NOTIFY_ERROR;
    }
    redirect(new moodle_url($baseurl, $groupid ? ['g' => $groupid] : []), $message, null, $type);
}

$canopen = votes::groups_for();
$tz = core_date::get_user_timezone_object();
$default = new DateTime('tomorrow 14:00', $tz);
$minimum = new DateTime('@' . (time() + votes::MIN_OPEN));
$minimum->setTimezone($tz);
$context = [
    'sesskey' => sesskey(),
    'actionurl' => $baseurl->out(false),
    'notconfigured' => !cloud_api::is_configured(),
    'canopen' => array_values(array_map(fn($g) => ['id' => (int)$g->id, 'name' => $g->name], $canopen)),
    'hascanopen' => (bool)$canopen,
    'onegroup' => count($canopen) === 1,
    'firstgroup' => $canopen ? (int)reset($canopen)->id : 0,
    'firstgroupname' => $canopen ? reset($canopen)->name : '',
    'options' => array_map(fn($o) => ['value' => $o], votes::default_options()),
    'extraoptions' => [['n' => 1], ['n' => 2]],
    'closes' => $default->format('Y-m-d\TH:i'),
    'minclose' => $minimum->format('Y-m-d\TH:i'),
    'manage' => $manage,
    'nogroups' => !$DB->record_exists('local_oksigeniamarandu_vgroup', []),
    'open' => [],
    'closed' => [],
    'groups' => [],
];

// The votes of the groups the person opens: open ones with their participation, the last closed ones with their totals.
$groupids = array_keys($canopen);
if ($groupids) {
    [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED);
    $polls = $DB->get_records_select(
        'local_oksigeniamarandu_vpoll',
        "groupid $insql",
        $params,
        'timecreated DESC',
        '*',
        0,
        40
    );
    foreach ($polls as $poll) {
        $item = ['id' => (int)$poll->id, 'group' => $canopen[$poll->groupid]->name, 'question' => $poll->question];
        if ($poll->status === 'open') {
            $item['closes'] = get_string('votes:ballot:closes', $component, votes::when((int)$poll->timeclose));
            $item['participation'] = get_string(
                'votes:participation',
                $component,
                (object)['voted' => votes::ballots((int)$poll->id), 'total' => (int)$poll->electorate]
            );
            $item['missing'] = array_values(array_map(
                fn($m) => ['memberid' => (int)$m->id, 'name' => $m->name],
                votes::without_ballot($poll)
            ));
            $item['hasmissing'] = (bool)$item['missing'];
            $context['open'][] = $item;
        } else {
            $options = json_decode($poll->options, true) ?: [];
            $totals = json_decode((string)$poll->results, true) ?: [];
            $most = max(1, max($totals ?: [0]));
            $item['closedat'] = get_string('votes:closedat', $component, votes::when((int)$poll->timeclosed));
            $item['participation'] = get_string(
                'votes:participation',
                $component,
                (object)['voted' => (int)$poll->voted, 'total' => (int)$poll->electorate]
            );
            $item['rows'] = [];
            foreach ($options as $i => $option) {
                $n = (int)($totals[$i] ?? 0);
                $item['rows'][] = ['label' => $option, 'n' => $n, 'width' => round(100 * $n / $most)];
            }
            $context['closed'][] = $item;
        }
    }
}
$context['hasopen'] = (bool)$context['open'];
$context['hasclosed'] = (bool)$context['closed'];

// The groups, their people and who opens votes, for whoever sets them up.
if ($manage) {
    $shown = optional_param('g', 0, PARAM_INT);
    $query = optional_param('q', '', PARAM_TEXT);
    foreach ($DB->get_records('local_oksigeniamarandu_vgroup', null, 'name ASC') as $group) {
        $people = [];
        foreach (votes::members((int)$group->id) as $member) {
            $people[] = ['id' => (int)$member->id, 'groupid' => (int)$group->id, 'name' => $member->name,
                'phone' => '+' . $member->phone, 'account' => (bool)$member->userid, 'canopen' => (bool)$member->canopen];
        }
        $item = ['id' => (int)$group->id, 'name' => $group->name, 'people' => $people, 'empty' => !$people,
            'count' => count($people), 'expanded' => $shown === (int)$group->id || count($context['groups']) === 0,
            'query' => $shown === (int)$group->id ? $query : '', 'results' => []];
        if ($item['query'] !== '') {
            $item['results'] = array_map(fn($u) => $u + ['groupid' => (int)$group->id], votes::find_users($query));
            $item['noresults'] = !$item['results'];
        }
        $context['groups'][] = $item;
    }
}

// A form with data-confirm asks before it goes: closing a vote and removing a group.
$PAGE->requires->js_init_code("document.addEventListener('submit', function(e) {" .
    " var m = e.target.getAttribute('data-confirm'); if (m && !window.confirm(m)) { e.preventDefault(); } });");

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_oksigeniamarandu/votes', $context);
echo $OUTPUT->footer();
