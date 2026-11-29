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
 * The callbacks of a tool used by several centres of one site, for the tests.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_oksigeniamarandu\local\scope_tool;

/**
 * The scope of a page for a person.
 *
 * @param int $userid The person.
 * @param string $pagina The address of the page.
 * @return string
 */
function local_oksigeniamarandu_oks_ambito(int $userid, string $pagina): string {
    foreach (scope_tool::$pages as $part => $scope) {
        if (strpos($pagina, $part) !== false) {
            return $scope;
        }
    }
    return '';
}

/**
 * The people of a scope.
 *
 * @param string $ambito The scope.
 * @return int[]
 */
function local_oksigeniamarandu_oks_personas(string $ambito): array {
    return scope_tool::$people[$ambito] ?? [];
}

/**
 * The help of the pieces, in the words of a scope.
 *
 * @param string $ambito The scope.
 * @return array
 */
function local_oksigeniamarandu_oks_ayudas(string $ambito = ''): array {
    return scope_tool::$helps ? ['desk.lend' => ['titulo' => 'Prestar', 'texto' => 'Presta un libro en ' . ($ambito ?: 'el sitio') . '.',
        'pasos' => '/help.php?library=' . $ambito]] : [];
}
