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
 * cli/setup.php --notices=local_oksigeniamarandu/outside --channels=telegram. And the menu of an area: the chats joined to
 * it open it on Telegram, what they press waits in a tray (--inbox) and the program answers each one in its chat
 * (--reply). The answer is always JSON; the exit code is not 0 only on a real error.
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
use local_oksigeniamarandu\local\outside;
use local_oksigeniamarandu\local\telegram_api;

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
    'menu-file' => '',
    'menu' => false,
    'menu-remove' => false,
    'inbox' => false,
    'reply' => 0,
    'buttons' => '',
    'optout' => 0,
    'optin' => 0,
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

The menu of an area (--area alone), on Telegram, for the chats joined to it:
--menu-file=PATH     Puts it (- for the standard input), as JSON: {command, title, text, prefix, buttons, wait,
                     textafter, welcome}. command (llaves) and title (Llaves) open it; text goes above its buttons, rows of
                     {text, data} with data starting with prefix (oke:), 64 bytes at most, or {text, url}; wait is the
                     note a press shows (empty for none); after a button in textafter, what the person writes in the
                     next 15 minutes goes to the tray too. With photo_b64 (a PNG or a JPEG in base64, 10 MB at most;
                     text, 1024 characters at most) the menu goes as that photo with its text below, uploaded once.
                     welcome (1000 characters at most) is what a chat reads when it joins by a code of the area,
                     instead of the welcome of the site, which speaks of every notice.
                     The chats get the command in the menu of their own chat: {menu, chats}.
--menu               The menu it has: {menu}.
--menu-remove        Takes it away: {removed, chats}.
--inbox              What waits in its tray, marked as collected: [{id, item, chat, action, text, time}] (items too,
                     if the chat is joined to more than one).
--reply=ID           Answers that of the tray in its chat alone, with --text-file, changing the message of the button
                     (below a photo, while it fits in 1024 characters; or a new one): {sent, edited}. Within the hour
                     of the press it goes at once; later, it waits for
                     the quiet hours ({waiting}) unless --urgent. If the chat left the area: {sent: false, gone}.
--buttons=JSON       Buttons below the answer: [[{\"text\":\"…\",\"data\":\"oke:…\"}]].
--optout=CHAT        With --item: that chat stops the notices of the area for the item; the rest stays: {changed, out}.
--optin=CHAT         With --item: takes it back.
-h, --help           This help.

Example:
  php cli/outside.php --area=llaves --item=1234 --code
  printf 'Tu tarjeta caduca el viernes.\\nPásate por secretaría.' | php cli/outside.php --area=llaves --item=1234 --send --text-file=- --ref=caduca-2026-12
  php cli/outside.php --area=llaves --menu-file=menu.json
  printf 'Tu tarjeta está activa.' | php cli/outside.php --reply=17 --text-file=-
";
    exit($unrecognised ? 1 : 0);
}

$component = 'local_oksigeniamarandu';
$area = (string)$options['area'];
$item = (int)$options['item'];

/**
 * The text given with --text-file, with its lines as they come.
 *
 * @param string $path The file, or - for the standard input.
 * @return string
 */
function local_oksigeniamarandu_outside_text(string $path): string {
    $text = $path === '-' ? (string)stream_get_contents(STDIN) : ($path !== '' ? (string)@file_get_contents($path) : '');
    return trim(str_replace(["\r\n", "\r"], "\n", $text));
}

try {
    if ((int)$options['reply'] > 0) {
        // An answer to something of the tray: its id says the area and the chat.
        $text = local_oksigeniamarandu_outside_text((string)$options['text-file']);
        $buttons = null;
        if (trim((string)$options['buttons']) !== '') {
            $buttons = json_decode((string)$options['buttons'], true);
            if (!is_array($buttons)) {
                local_oksigeniamarandu_outside_say(['error' => '--buttons is not JSON: [[{"text":"…","data":"…"}]].'], 2);
            }
        }
        if ($text === '') {
            local_oksigeniamarandu_outside_say(['error' => 'The answer says nothing: --text-file.'], 2);
        }
        $answer = outside::reply((int)$options['reply'], $text, $buttons, (bool)$options['urgent']);
        local_oksigeniamarandu_outside_say($answer, isset($answer['error']) ? 2 : 0);
    }
    if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $area)) {
        local_oksigeniamarandu_outside_say(['error' => 'An --area of lowercase letters, please.'], 2);
    }
    if ($options['menu']) {
        local_oksigeniamarandu_outside_say(['menu' => outside::menu($area)]);
    }
    if ($options['menu-file'] !== '' || $options['menu-remove']) {
        $menu = null;
        if ($options['menu-file'] !== '') {
            $menu = json_decode(local_oksigeniamarandu_outside_text((string)$options['menu-file']), true);
            if (!is_array($menu)) {
                local_oksigeniamarandu_outside_say(['error' => 'The menu is not JSON: --menu-file.'], 2);
            }
        }
        $kept = outside::set_menu($area, $menu);
        $chats = telegram_api::is_configured() ? outside::sync_commands(telegram_api::from_config()) : null;
        local_oksigeniamarandu_outside_say(($kept === null ? ['removed' => true] : ['menu' => $kept]) + ['chats' => $chats]);
    }
    if ($options['inbox']) {
        local_oksigeniamarandu_outside_say(outside::inbox($area));
    }
    if ($item <= 0) {
        local_oksigeniamarandu_outside_say(['error' => 'An --item above 0, please.'], 2);
    }
    if ((int)$options['optout'] > 0 || (int)$options['optin'] > 0) {
        $out = (int)$options['optout'] > 0;
        $answer = outside::set_optout($area, $item, $out ? (int)$options['optout'] : (int)$options['optin'], $out);
        local_oksigeniamarandu_outside_say($answer, isset($answer['error']) ? 2 : 0);
    }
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
        $unlinked = api::unlink($component, $item, null, $area);
        if (outside::menu($area) && telegram_api::is_configured()) {
            // Whoever is no longer joined to the area loses its command.
            outside::sync_commands(telegram_api::from_config());
        }
        local_oksigeniamarandu_outside_say(['unlinked' => $unlinked]);
    }
    if ($options['send']) {
        $text = local_oksigeniamarandu_outside_text((string)$options['text-file']);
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
    local_oksigeniamarandu_outside_say(['error' => 'Nothing to do: --code, --send, --joined, --unlink, --optout or --optin.'], 2);
} catch (\invalid_parameter_exception $e) {
    // What was given is not right: the menu or the buttons, saying what.
    local_oksigeniamarandu_outside_say(['error' => $e->debuginfo ?: $e->getMessage()], 2);
} catch (\Throwable $e) {
    local_oksigeniamarandu_outside_say(['error' => $e->getMessage()], 1);
}
