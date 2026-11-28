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
 * Notices by Telegram from the organization's own programs, outside the platform: the code that joins a chat to one of
 * their items (an area, such as keys, and its number), and a notice to the chats joined to it, with its text as it comes.
 * The notice is Marandu's «outside», only by Telegram; it is switched on once with
 * cli/setup.php --notices=local_oksigeniamarandu/outside --channels=telegram. The answer is always JSON; the exit code is
 * not 0 only on a real error.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_oksigeniamarandu\api;
use local_oksigeniamarandu\local\consent;

[$options, $unrecognised] = cli_get_params([
    'help' => false,
    'area' => '',
    'item' => 0,
    'code' => false,
    'send' => false,
    'text-file' => '',
    'url' => '',
    'urgent' => false,
    'valid' => 48,
    'ref' => '',
    'joined' => false,
    'unlink' => false,
], ['h' => 'help']);

/**
 * Says it in JSON and ends.
 *
 * @param array $answer
 * @param int $exit
 */
function local_oksigeniamarandu_outside_say(array $answer, int $exit = 0): void {
    echo json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    exit($exit);
}

if ($options['help'] || $unrecognised) {
    echo "Notices by Telegram from the organization's own programs: a chat joins an item (--area and --item) with a code,
and the notices to that item reach it. The answer is always JSON.

--area=NAME          The kind of item: lowercase letters, digits and underscores (such as llaves).
--item=N             Its number (such as the card of a door).
--code               The code that joins a chat to it, and its link to Telegram: {code, telegram}. The same while
                     nobody has used it; once used, a new one, for another person.
--send               A notice to the chats joined to it: {queued, repeated}.
--text-file=PATH     Its text (- for the standard input). Its first line goes in bold.
--url=URL            Where its button goes, on this site.
--urgent             Also in the quiet hours.
--valid=HOURS        After how long it is no longer worth sending (48).
--ref=TEXT           The same notice for the same item goes once: a second --send with it queues nothing.
--joined             How many chats are joined to it: {chats}.
--unlink             Lets go of the chats joined to it: {unlinked}.
-h, --help           This help.

Example:
  php cli/outside.php --area=llaves --item=1234 --code
  printf 'Tu tarjeta caduca el viernes.\\nPásate por secretaría.' | php cli/outside.php --area=llaves --item=1234 --send --text-file=- --ref=caduca-2026-12
";
    exit($unrecognised ? 1 : 0);
}

$component = 'local_oksigeniamarandu';
$area = (string)$options['area'];
$item = (int)$options['item'];
if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $area) || $item <= 0) {
    local_oksigeniamarandu_outside_say(['error' => 'An --area of lowercase letters and an --item above 0, please.'], 2);
}

try {
    if ($options['code']) {
        $code = api::invite($component, $item, null, $area);
        local_oksigeniamarandu_outside_say(['code' => $code, 'telegram' => (string)api::join_url('telegram', $code)]);
    }
    if ($options['joined']) {
        $chats = $DB->count_records_select(
            consent::LINKS,
            'component = ? AND area = ? AND itemid = ? AND contactid IS NOT NULL',
            [$component, $area, $item]
        );
        local_oksigeniamarandu_outside_say(['chats' => $chats]);
    }
    if ($options['unlink']) {
        local_oksigeniamarandu_outside_say(['unlinked' => api::unlink($component, $item, null, $area)]);
    }
    if ($options['send']) {
        $path = (string)$options['text-file'];
        $text = $path === '-' ? (string)stream_get_contents(STDIN) : ($path !== '' ? (string)@file_get_contents($path) : '');
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') {
            local_oksigeniamarandu_outside_say(['error' => 'The notice says nothing: --text-file.'], 2);
        }
        $url = trim((string)$options['url']) !== '' ? new moodle_url(trim((string)$options['url'])) : null;
        $answer = api::outside(
            $area,
            $item,
            $text,
            $url,
            (bool)$options['urgent'],
            max(1, (int)$options['valid']) * HOURSECS,
            trim((string)$options['ref'])
        );
        if (!in_array($component . '/outside', \local_oksigeniamarandu\local\notices::enabled('telegram'), true)) {
            // Nothing goes until the notice is switched on: said, so that a 0 is not read as «nobody joined».
            $answer['off'] = 'cli/setup.php --notices=local_oksigeniamarandu/outside --channels=telegram';
        }
        local_oksigeniamarandu_outside_say($answer);
    }
    local_oksigeniamarandu_outside_say(['error' => 'Nothing to do: --code, --send, --joined or --unlink.'], 2);
} catch (\Throwable $e) {
    local_oksigeniamarandu_outside_say(['error' => $e->getMessage()], 1);
}
