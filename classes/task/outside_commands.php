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

use local_oksigeniamarandu\local\outside;
use local_oksigeniamarandu\local\telegram_api;

/**
 * After a chat joins an area with a menu, or changes its language: the menu of commands of each such chat, with the
 * command of its area.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class outside_commands extends \core\task\adhoc_task {
    /**
     * Queues it once, if some area has a menu.
     */
    public static function queue(): void {
        if (outside::menus()) {
            \core\task\manager::queue_adhoc_task(new self(), true);
        }
    }

    /**
     * Puts the menus that changed.
     */
    public function execute() {
        if (!telegram_api::is_configured()) {
            return;
        }
        $counts = outside::sync_commands(telegram_api::from_config());
        mtrace('Menus of the chats of the areas: ' . $counts['set'] . ' put, ' . $counts['removed'] . ' taken away.');
    }
}
