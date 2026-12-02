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
 * The ballot of a vote of a group, without an account: the link of each person carries its key after the #, which the
 * browser never sends to the web server, so it stays out of its logs. The page reads it and asks with a POST: «view»
 * shows the vote and changes nothing (the programs that look at a link may open it too), «cast» votes once.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Whoever votes has no account; the key of their link is the way in.
define('NO_MOODLE_COOKIES', true);

require(__DIR__ . '/../../config.php');

use local_oksigeniamarandu\local\cards;
use local_oksigeniamarandu\local\votes;

$component = 'local_oksigeniamarandu';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = optional_param('action', '', PARAM_ALPHA);
    $key = optional_param('k', '', PARAM_ALPHANUMEXT);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if ($action === 'cast') {
        echo json_encode(['state' => votes::cast($key, optional_param('choice', -1, PARAM_INT))]);
    } else {
        $vote = votes::view($key);
        echo json_encode($vote === null ? ['state' => 'gone'] : ['state' => 'open'] + $vote);
    }
    die();
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/oksigeniamarandu/vote.php'));
$PAGE->set_pagelayout('embedded');
$PAGE->blocks->show_only_fake_blocks(true);
$sitename = cards::org();
$initials = '';
foreach (preg_split('/\s+/', core_text::strtoupper($sitename)) as $word) {
    if (core_text::strlen($initials) < 2 && preg_match('/^\p{L}/u', $word)) {
        $initials .= core_text::substr($word, 0, 1);
    }
}
$PAGE->set_title(get_string('votes:ballot:title', $component));
$PAGE->requires->js(new moodle_url('/local/oksigeniamarandu/js/vote.js'));

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_oksigeniamarandu/vote_ballot', [
    'sitename' => $sitename,
    'initials' => $initials,
    'actionurl' => $PAGE->url->out(false),
    'confirm' => get_string('votes:ballot:confirm', $component, '%s'),
    'closes' => get_string('votes:ballot:closes', $component, '%s'),
]);
echo $OUTPUT->footer();
