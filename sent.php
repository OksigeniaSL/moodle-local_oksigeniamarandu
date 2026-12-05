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
 * The page «Mail sent», only for whoever runs the site: every mail of the tools in one place, found by a person, an
 * address, words of its subject, its tool, what became of it or its days; and each one as it went.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_oksigeniamarandu\local\mail\mailer;
use local_oksigeniamarandu\local\mail\sent_page;
use local_oksigeniamarandu\local\panel;

admin_externalpage_setup('local_oksigeniamarandu_sent', '', null, '', ['nosearch' => true]);

$component = 'local_oksigeniamarandu';
$baseurl = new moodle_url('/local/oksigeniamarandu/sent.php');
$filter = sent_page::filter();
$id = optional_param('id', 0, PARAM_INT);
$now = time();
$row = $id ? $DB->get_record(mailer::TABLE, ['id' => $id]) : null;

$PAGE->set_heading(get_string('sent:title', $component));
$PAGE->set_secondary_navigation(false);
$PAGE->blocks->show_only_fake_blocks(true);
$PAGE->add_header_action($OUTPUT->render_from_template(
    'local_oksigeniamarandu/panel_links',
    ['links' => panel::links('sent'), 'extra' => \local_oksigeniamarandu\api::proposal_button(
        $component,
        get_string('sent:title', $component)
    )]
));
echo $OUTPUT->header();
if ($row) {
    echo $OUTPUT->render_from_template('local_oksigeniamarandu/sent_letter', sent_page::letter($row, $now, $filter, $baseurl));
} else {
    echo $OUTPUT->render_from_template('local_oksigeniamarandu/sent', [
        'lead' => get_string('sent:lead', $component),
        'gone' => $id ? get_string('sent:gone', $component) : '',
    ] + sent_page::list($filter, $now, $baseurl));
}
echo $OUTPUT->footer();
