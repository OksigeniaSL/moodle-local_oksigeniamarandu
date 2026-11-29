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
 * A tool used by several centres of one site, which says the centre of each page, its people and its help, for the tests.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scope_tool {
    /** @var array The scope of each page, by a part of its address: the first that it contains. */
    public static $pages = [];

    /** @var array The people of each scope (user ids). */
    public static $people = [];

    /** @var bool Whether it gives help of its pieces, in the words of the scope. */
    public static $helps = false;

    /**
     * Forgets everything: the tool behaves as one without scopes.
     */
    public static function forget(): void {
        self::$pages = [];
        self::$people = [];
        self::$helps = false;
    }
}
