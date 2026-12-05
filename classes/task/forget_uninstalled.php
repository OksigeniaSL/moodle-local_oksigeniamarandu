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

use local_oksigeniamarandu\local\consent;

/**
 * Forgets, once a day, the links of the plugins that were uninstalled (their numbers and chats stop standing for items
 * that no longer exist), and the copies of the mails sent older than they are kept («Mail sent»).
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forget_uninstalled extends \core\task\scheduled_task {
    /**
     * Name of the task, for the administration.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task:forgetuninstalled', 'local_oksigeniamarandu');
    }

    /**
     * Forgets the links of the plugins that are gone, and the old copies of the mails.
     */
    public function execute() {
        $forgotten = consent::forget_uninstalled();
        if ($forgotten) {
            mtrace("Links of uninstalled plugins forgotten: $forgotten");
        }
        \local_oksigeniamarandu\local\mail\sent::forget(time());
        \local_oksigeniamarandu\local\mail\inbox::forget_files(time());
    }
}
