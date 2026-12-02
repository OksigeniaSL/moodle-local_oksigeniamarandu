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

namespace local_oksigeniamarandu\task;

use local_oksigeniamarandu\local\calendar;
use local_oksigeniamarandu\local\weekly;

/**
 * Prepares the posts of the calendar of the site for the channel of Telegram: «This week» and «No class tomorrow».
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class channel_calendar extends \core\task\scheduled_task {
    /**
     * Name of the task, for the administration.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:channelcalendar', 'local_oksigeniamarandu');
    }

    /**
     * Prepares them, and «The week» if the site has it; without a channel or a calendar, nothing.
     */
    public function execute() {
        $counts = calendar::prepare();
        if (array_sum($counts)) {
            mtrace('Marandu, the calendar of the channel: ' . json_encode($counts));
        }
        $counts = weekly::prepare();
        if (array_sum($counts)) {
            mtrace('Marandu, the week of the channel: ' . json_encode($counts));
        }
    }
}
