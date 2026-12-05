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
 * What to call a person of an account, wherever Marandu says their name alone: «Hello, Raquel», «Raquel passed it to
 * you», the signature of whoever has none of their own.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class names {
    /**
     * The name the person goes by: as Oksigenia Family says it (0.3.48 or later: the name of their family records, or
     * the alternate name of a person of the staff); without it, the alternate name of the account of a person of the
     * staff (anybody else may have written anything in it); else the first name.
     *
     * @param \stdClass|null $user The account, with id, firstname and, if it has it, alternatename.
     * @return string Empty without an account.
     */
    public static function call(?\stdClass $user): string {
        if (!$user || empty($user->id)) {
            return '';
        }
        if (method_exists('\local_oksigeniafamily\api', 'call_name_of_user')) {
            $name = \local_oksigeniafamily\api::call_name_of_user((int)$user->id);
            if ($name !== '') {
                return $name;
            }
        } else {
            $alternate = trim((string)($user->alternatename ?? ''));
            if ($alternate !== '' && self::staff((int)$user->id)) {
                return $alternate;
            }
        }
        return trim((string)($user->firstname ?? ''));
    }

    /**
     * Whether an account is of the staff: a role of teacher, non-editing teacher, manager or course creator somewhere.
     *
     * @param int $userid
     * @return bool
     */
    public static function staff(int $userid): bool {
        global $DB;
        return $DB->record_exists_sql(
            "SELECT 1
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid
              WHERE ra.userid = :userid AND r.archetype IN ('editingteacher', 'teacher', 'manager', 'coursecreator')",
            ['userid' => $userid]
        );
    }
}
