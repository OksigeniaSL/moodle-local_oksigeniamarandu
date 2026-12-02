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
 * The menu of the items of an area outside the platform, on Telegram (the cards of the doors of the organization's own
 * program, say). The chats joined to the area open it with its command, which they find in the menu of their own chat,
 * or by writing its word; what they press, and what they write after a button that asks for it, waits in a tray that the
 * program collects (cli/outside.php --inbox) and answers in that chat alone (--reply). A chat can stop the notices of the
 * area and keep everything else (--optout).
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class outside {
    /** The tray. */
    public const TABLE = 'local_oksigeniamarandu_outin';
    /** How long after a button that asks for it the next text the person writes goes to the tray. */
    public const TEXTWAIT = 15 * MINSECS;
    /** How long a press is a conversation: inside it, its reply goes also in the quiet hours. */
    public const FRESH = HOURSECS;
    /** The plugin the items of these areas are joined to. */
    private const COMPONENT = 'local_oksigeniamarandu';
    /** The setting of the menu of an area, followed by its name. */
    private const SETTING = 'outsidemenu_';
    /** The chats that have their own menu of commands, and what it holds. */
    private const CHATS = 'outsidechats';
    /** The beginnings of the buttons of Marandu itself (questions, the channel, languages), which no menu can take. */
    private const TAKEN = ['a:', 'p:', 'lang:', 'tg:'];
    /** Where the photo of a menu is kept, in the files of the site. */
    private const PHOTOS = 'outsidemenu';
    /** How long the text below a photo can be on Telegram. */
    private const CAPTION = 1024;
    /** How big a photo can be on Telegram. */
    private const PHOTOMAX = 10 * 1024 * 1024;

    /**
     * The menu of an area.
     *
     * @param string $area The area.
     * @return array|null command, title, text, prefix, buttons (as Telegram takes them), wait and textafter; null if none.
     */
    public static function menu(string $area): ?array {
        $menu = json_decode((string)get_config(self::COMPONENT, self::SETTING . $area), true);
        return is_array($menu) ? $menu : null;
    }

    /**
     * What a chat reads when it joins by a code of an area whose menu has a welcome: only what that area sends, instead
     * of the welcome of the site, which speaks of every notice.
     *
     * @param string $code The code it joined with, as Marandu keeps it.
     * @return string|null The welcome; null if the code is not of an area, or its area has none.
     */
    public static function welcome(string $code): ?string {
        global $DB;
        $link = $DB->get_record(consent::LINKS, ['code' => $code, 'component' => self::COMPONENT]);
        if (!$link || (string)$link->area === '') {
            return null;
        }
        $welcome = trim((string)(self::menu((string)$link->area)['welcome'] ?? ''));
        return $welcome === '' ? null : $welcome;
    }

    /**
     * The menus of every area that has one.
     *
     * @return array By area.
     */
    public static function menus(): array {
        $list = [];
        foreach ((array)get_config(self::COMPONENT) as $name => $value) {
            if (str_starts_with($name, self::SETTING)) {
                $menu = json_decode((string)$value, true);
                if (is_array($menu)) {
                    $list[substr($name, strlen(self::SETTING))] = $menu;
                }
            }
        }
        ksort($list);
        return $list;
    }

    /**
     * Puts the menu of an area, or takes it away.
     *
     * @param string $area The area.
     * @param array|null $menu command, title, text, prefix, buttons (rows of text and data or url), wait, textafter,
     *                         photo_b64 (a PNG or a JPEG in base64: the menu goes as that photo, with its text below) and
     *                         welcome (what a chat reads when it joins by a code of the area, instead of the welcome of
     *                         the site); null to take it away.
     * @return array|null The menu as it was kept.
     * @throws \invalid_parameter_exception If something of it is not right, saying what.
     */
    public static function set_menu(string $area, ?array $menu): ?array {
        if ($menu === null) {
            self::keep_photo($area, null);
            unset_config(self::SETTING . $area, self::COMPONENT);
            return null;
        }
        $command = strtolower(trim((string)($menu['command'] ?? '')));
        if (!preg_match('/^[a-z0-9_]{1,32}$/', $command)) {
            throw new \invalid_parameter_exception('command: 1 to 32 lowercase letters, digits or _');
        }
        if (telegram_menu::command($command) !== null) {
            throw new \invalid_parameter_exception('command: the menu of the bot already has /' . $command);
        }
        $prefix = (string)($menu['prefix'] ?? '');
        $taken = str_starts_with($prefix, 'mrd') || in_array($prefix, self::TAKEN, true);
        if (!preg_match('/^[a-z0-9_]{1,16}:$/', $prefix) || $taken) {
            throw new \invalid_parameter_exception('prefix: 1 to 16 lowercase letters, digits or _, and a colon (not mrd…, nor '
                . implode(' ', self::TAKEN) . ')');
        }
        foreach (self::menus() as $other => $theirs) {
            if ($other !== $area && ($theirs['command'] === $command || $theirs['prefix'] === $prefix)) {
                throw new \invalid_parameter_exception('command and prefix: the menu of ' . $other . ' has them');
            }
        }
        $title = trim((string)($menu['title'] ?? ''));
        if ($title === '' || \core_text::strlen($title) > 64) {
            throw new \invalid_parameter_exception('title: 1 to 64 characters');
        }
        $text = trim((string)($menu['text'] ?? ''));
        if ($text === '' || \core_text::strlen($text) > 4000) {
            throw new \invalid_parameter_exception('text: 1 to 4000 characters');
        }
        $buttons = self::buttons($menu['buttons'] ?? null, $prefix);
        if (!$buttons) {
            throw new \invalid_parameter_exception('buttons: at least one');
        }
        $wait = trim((string)($menu['wait'] ?? ''));
        if (\core_text::strlen($wait) > 200) {
            throw new \invalid_parameter_exception('wait: 200 characters at most');
        }
        $after = array_values(array_unique(array_map('strval', (array)($menu['textafter'] ?? []))));
        foreach ($after as $data) {
            if (!str_starts_with($data, $prefix) || strlen($data) > 64) {
                throw new \invalid_parameter_exception('textafter: each, the data of a button, starting with ' . $prefix);
            }
        }
        $photo = null;
        if (trim((string)($menu['photo_b64'] ?? '')) !== '') {
            $photo = base64_decode(preg_replace('/\s+/', '', (string)$menu['photo_b64']), true);
            $type = $photo ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($photo) : '';
            if (!in_array($type, ['image/png', 'image/jpeg'], true) || strlen($photo) > self::PHOTOMAX) {
                throw new \invalid_parameter_exception('photo_b64: a PNG or a JPEG in base64, 10 MB at most');
            }
            if (\core_text::strlen($text) > self::CAPTION) {
                throw new \invalid_parameter_exception('text: with a photo, 1024 characters at most');
            }
        }
        $welcome = trim((string)($menu['welcome'] ?? ''));
        if (\core_text::strlen($welcome) > 1000) {
            throw new \invalid_parameter_exception('welcome: 1000 characters at most');
        }
        $clean = ['command' => $command, 'title' => $title, 'text' => $text, 'prefix' => $prefix, 'buttons' => $buttons,
            'wait' => $wait, 'textafter' => $after, 'photo' => self::keep_photo($area, $photo), 'welcome' => $welcome];
        set_config(self::SETTING . $area, json_encode($clean, JSON_UNESCAPED_UNICODE), self::COMPONENT);
        return $clean;
    }

    /**
     * Rows of buttons as Telegram takes them, from rows of text and data (which starts with the prefix of the area) or text
     * and an https address.
     *
     * @param mixed $rows The rows; null for none.
     * @param string $prefix The prefix of the data of the area.
     * @return array
     * @throws \invalid_parameter_exception If something of them is not right, saying what.
     */
    public static function buttons($rows, string $prefix): array {
        if ($rows === null) {
            return [];
        }
        if (!is_array($rows) || count($rows) > 10) {
            throw new \invalid_parameter_exception('buttons: rows of buttons, 10 rows at most');
        }
        $clean = [];
        foreach (array_values($rows) as $row) {
            if (!is_array($row) || !$row || count($row) > 4) {
                throw new \invalid_parameter_exception('buttons: each row, 1 to 4 buttons');
            }
            $line = [];
            foreach (array_values($row) as $button) {
                $text = is_array($button) ? trim((string)($button['text'] ?? '')) : '';
                if ($text === '' || \core_text::strlen($text) > 64) {
                    throw new \invalid_parameter_exception('buttons: each with a text of 1 to 64 characters');
                }
                if (isset($button['url'])) {
                    $url = (string)$button['url'];
                    if (!str_starts_with($url, 'https://') || clean_param($url, PARAM_URL) !== $url) {
                        throw new \invalid_parameter_exception('buttons: an address, with https');
                    }
                    $line[] = ['text' => $text, 'url' => $url];
                    continue;
                }
                $data = (string)($button['data'] ?? $button['callback_data'] ?? '');
                if ($prefix === '' || !str_starts_with($data, $prefix) || strlen($data) > 64 || $data === $prefix) {
                    $start = $prefix ?: 'the prefix of the menu of the area';
                    throw new \invalid_parameter_exception('buttons: data that starts with ' . $start . ', 64 bytes at most');
                }
                $line[] = ['text' => $text, 'callback_data' => $data];
            }
            $clean[] = $line;
        }
        return $clean;
    }

    /**
     * The scope of the «no» of a chat to the notices of an area alone.
     *
     * @param string $area The area.
     * @return string
     */
    public static function scope(string $area): string {
        return self::COMPONENT . '/' . $area;
    }

    /**
     * A button of the menu of an area, pressed: it goes to the tray, and the button stops waiting with the word of the
     * menu (wait), as a note that fades. Only from a chat joined to the area; a press that comes twice counts once.
     *
     * @param array $query The callback_query of Telegram.
     * @param int|null $now The time, for the tests.
     * @return array|null The answer, as a method of the Bot API; null if it is not a button of a menu of an area.
     */
    public static function callback(array $query, ?int $now = null): ?array {
        global $DB;
        $data = (string)($query['data'] ?? '');
        $chat = $query['message']['chat'] ?? [];
        if ($data === '' || ($chat['type'] ?? '') !== 'private') {
            return null;
        }
        foreach (self::menus() as $area => $menu) {
            if (!str_starts_with($data, $menu['prefix'])) {
                continue;
            }
            $answer = ['method' => 'answerCallbackQuery', 'callback_query_id' => (string)($query['id'] ?? '')];
            $contact = self::contact(telegram::address((string)$chat['id']));
            $items = $contact ? self::items((int)$contact->id, $area) : [];
            if (!$items) {
                // No longer joined: the button only stops waiting.
                return $answer;
            }
            $ref = 'tgq.' . ($query['id'] ?? '');
            if (!$DB->record_exists(self::TABLE, ['ref' => $ref])) {
                $DB->insert_record(self::TABLE, (object)['area' => $area, 'itemid' => $items[0], 'contactid' => $contact->id,
                    'action' => \core_text::substr($data, 0, 64), 'body' => null,
                    'messageid' => (int)($query['message']['message_id'] ?? 0),
                    'photo' => isset($query['message']['photo']) ? 1 : 0, 'ref' => $ref, 'timecreated' => $now ?? time()]);
            }
            if ($menu['wait'] !== '') {
                $answer['text'] = $menu['wait'];
            }
            return $answer;
        }
        return null;
    }

    /**
     * The menu of an area, asked with its command by a chat joined to it.
     *
     * @param string $address The chat, as Marandu keeps it.
     * @param string $word The command, without the slash.
     * @param telegram_api|null $api The bot, to upload the photo of the menu the first time.
     * @return array|false|null The menu, as a method of the Bot API; false if it went already; null if it is not the
     *                          command of a menu of the chat.
     */
    public static function command(string $address, string $word, ?telegram_api $api = null): array|false|null {
        $word = strtolower($word);
        foreach (self::of($address) as $menu) {
            if ($menu['command'] === $word) {
                return self::show($address, $menu, $api);
            }
        }
        return null;
    }

    /**
     * Something a chat joined to an area wrote: the text after a button that asks for it goes to the tray (and the chat
     * reads the word of the menu, if it has one); the word of a menu, or its command without the slash, opens it.
     *
     * @param string $address The chat, as Marandu keeps it.
     * @param string $text What it wrote.
     * @param array $message The message, as Telegram sends it.
     * @param int|null $now The time, for the tests.
     * @param telegram_api|null $api The bot, to upload the photo of the menu the first time.
     * @return array|false|null The answer, as a method of the Bot API; false if it was taken with nothing to answer; null
     *                          if it is not for a menu.
     */
    public static function text(
        string $address,
        string $text,
        array $message,
        ?int $now = null,
        ?telegram_api $api = null
    ): array|false|null {
        global $DB;
        $now = $now ?? time();
        $contact = self::contact($address);
        $menus = $contact ? self::of($address) : [];
        if (!$menus) {
            return null;
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($menus), SQL_PARAMS_NAMED);
        $last = $DB->get_records_select(
            self::TABLE,
            "contactid = :contactid AND area $in",
            $params + ['contactid' => $contact->id],
            'id DESC',
            '*',
            0,
            1
        );
        $last = reset($last);
        $asks = $last && trim((string)$last->body) === '' && (int)$last->timecreated > $now - self::TEXTWAIT
            && in_array($last->action, $menus[$last->area]['textafter'] ?? [], true);
        if ($asks) {
            $ref = 'tg.' . telegram::chat($address) . '.' . ($message['message_id'] ?? '');
            if (!$DB->record_exists(self::TABLE, ['ref' => $ref])) {
                $items = self::items((int)$contact->id, $last->area);
                $DB->insert_record(self::TABLE, (object)['area' => $last->area, 'itemid' => $items[0] ?? $last->itemid,
                    'contactid' => $contact->id, 'action' => $last->action, 'body' => \core_text::substr($text, 0, 4000),
                    'messageid' => 0, 'ref' => $ref, 'timecreated' => $now]);
            }
            $wait = $menus[$last->area]['wait'];
            return $wait === '' ? false : ['method' => 'sendMessage', 'chat_id' => telegram::chat($address), 'text' => $wait];
        }
        $said = \core_text::strtolower(trim($text, " \t\n\r\0\x0B/"));
        foreach ($menus as $menu) {
            if ($said === \core_text::strtolower($menu['title']) || $said === $menu['command']) {
                return self::show($address, $menu, $api);
            }
        }
        return null;
    }

    /**
     * What a chat joined to an area reads when it writes something nobody takes: the menu, instead of «this chat only
     * sends notices».
     *
     * @param string $address The chat, as Marandu keeps it.
     * @param telegram_api|null $api The bot, to upload the photo of the menu the first time.
     * @return array|false|null The menu, as a method of the Bot API; false if it went already; null if the chat has none.
     */
    public static function instead(string $address, ?telegram_api $api = null): array|false|null {
        $menus = self::of($address);
        return $menus ? self::show($address, reset($menus), $api) : null;
    }

    /**
     * What waits in the tray of an area, which is marked as collected: each with id, item (the newest the chat is joined
     * to; items, if it is joined to more than one), chat (the number of Marandu for it), action (the data of the button),
     * text (what it wrote after it, or empty) and time.
     *
     * @param string $area The area.
     * @param int|null $now The time, for the tests.
     * @return array
     */
    public static function inbox(string $area, ?int $now = null): array {
        global $DB;
        $rows = $DB->get_records_select(
            self::TABLE,
            'area = :area AND timetaken IS NULL',
            ['area' => $area],
            'id ASC',
            '*',
            0,
            500
        );
        $list = [];
        foreach ($rows as $row) {
            $entry = ['id' => (int)$row->id, 'item' => (int)$row->itemid, 'chat' => (int)$row->contactid,
                'action' => (string)$row->action, 'text' => (string)$row->body, 'time' => (int)$row->timecreated];
            $items = self::items((int)$row->contactid, $area);
            if (count($items) > 1) {
                $entry['items'] = $items;
            }
            $list[] = $entry;
        }
        if ($rows) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED);
            $DB->set_field_select(self::TABLE, 'timetaken', $now ?? time(), "id $in", $params);
        }
        return $list;
    }

    /**
     * Answers something of the tray, in its chat and nobody else's: the message with the button pressed becomes the answer
     * (Telegram lets a bot change its messages for two days; below a photo, up to 1024 characters) or, if it cannot, the
     * answer goes as a new one. Inside the hour
     * after the press it goes at once, the quiet hours too: the person is waiting. Later, it waits for them unless urgent.
     *
     * @param int $id The id in the tray.
     * @param string $text The answer; with several lines, the first goes in bold.
     * @param array|null $buttons Rows of buttons below (text and data, which starts with the prefix of the area, or text
     *                            and an https address); null for none.
     * @param bool $urgent Also in the quiet hours.
     * @param telegram_api|null $api The bot; null for the one of the site.
     * @param int|null $now The time, for the tests.
     * @return array sent and edited; waiting (until when) if it has to wait; sent false and gone if the chat left the
     *               area; or error, if there is no such id or no text.
     * @throws \invalid_parameter_exception If the buttons are not right.
     * @throws api_exception If Telegram refuses it or cannot be reached.
     */
    public static function reply(
        int $id,
        string $text,
        ?array $buttons,
        bool $urgent,
        ?telegram_api $api = null,
        ?int $now = null
    ): array {
        global $DB;
        $now = $now ?? time();
        $row = $DB->get_record(self::TABLE, ['id' => $id]);
        if (!$row) {
            return ['error' => 'There is nothing with that id in the tray.'];
        }
        $contact = $DB->get_record(consent::CONTACTS, ['id' => $row->contactid]);
        if (!$contact || !telegram::is_chat($contact->phone) || !self::items((int)$contact->id, $row->area)) {
            // It left the area meanwhile: nothing goes.
            return ['sent' => false, 'gone' => true];
        }
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') {
            return ['error' => 'The answer says nothing.'];
        }
        $menu = self::menu($row->area);
        $rows = $buttons ? self::buttons($buttons, $menu['prefix'] ?? '') : [];
        if (!$urgent && (int)$row->timecreated < $now - self::FRESH && queue::is_quiet($now)) {
            return ['waiting' => queue::quiet_end($now)];
        }
        $api = $api ?? telegram_api::from_config();
        $chat = telegram::chat($contact->phone);
        $edited = false;
        $messageid = (int)$row->messageid;
        $photo = !empty($row->photo);
        if ($messageid > 0 && (!$photo || \core_text::strlen($text) <= self::CAPTION)) {
            try {
                if ($photo) {
                    $api->edit_caption($chat, $messageid, $text, $rows);
                } else {
                    $api->edit_buttons($chat, $messageid, $text, $rows);
                }
                $edited = true;
            } catch (api_exception $e) {
                // Too old to change, or gone: a new message.
                $edited = false;
            }
        }
        if (!$edited) {
            $messageid = $api->send_buttons($chat, $text, $rows);
            $photo = false;
        }
        $DB->update_record(self::TABLE, (object)['id' => $row->id, 'messageid' => $messageid, 'photo' => $photo ? 1 : 0,
            'timereplied' => $now]);
        return ['sent' => true, 'edited' => $edited];
    }

    /**
     * A chat says no to the notices of an area for an item, or takes it back: only those; the rest it joined for, and the
     * menu of the area, stay. With its trail, like every other «no».
     *
     * @param string $area The area.
     * @param int $itemid The item.
     * @param int $contactid The chat, as the tray gives it.
     * @param bool $out No more.
     * @return array changed and out, or error.
     */
    public static function set_optout(string $area, int $itemid, int $contactid, bool $out): array {
        global $DB;
        $joined = $DB->record_exists(consent::LINKS, ['component' => self::COMPONENT, 'area' => $area, 'itemid' => $itemid,
            'contactid' => $contactid]);
        $contact = $joined ? $DB->get_record(consent::CONTACTS, ['id' => $contactid]) : null;
        if (!$contact) {
            return ['error' => 'That chat is not joined to that item.'];
        }
        $changed = consent::set_optout($contact, self::scope($area), $out, 'outside:' . $area, self::COMPONENT, $itemid);
        return ['changed' => $changed, 'out' => $out];
    }

    /**
     * Gives each chat joined to an area with a menu the commands of the bot plus the command of that menu, in the menu of
     * its own chat, and puts back the menu of every chat to those that no longer have one. Only what changed goes to
     * Telegram.
     *
     * @param telegram_api $api The bot.
     * @return array set and removed: how many chats.
     */
    public static function sync_commands(telegram_api $api): array {
        global $DB, $CFG;
        $menus = self::menus();
        $want = [];
        if ($menus) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($menus), SQL_PARAMS_NAMED);
            $rows = $DB->get_recordset_sql(
                'SELECT l.id, l.area, c.phone, c.lang
                   FROM {' . consent::LINKS . '} l
                   JOIN {' . consent::CONTACTS . "} c ON c.id = l.contactid
                  WHERE l.component = :component AND l.area $in AND c.status = 'active'",
                $params + ['component' => self::COMPONENT]
            );
            $languages = telegram_menu::languages();
            foreach ($rows as $row) {
                if (!telegram::is_chat($row->phone)) {
                    continue;
                }
                if (!isset($want[$row->phone])) {
                    $lang = isset($languages[(string)$row->lang]) ? (string)$row->lang : $CFG->lang;
                    $want[$row->phone] = telegram_menu::list($lang);
                }
                $command = ['command' => $menus[$row->area]['command'], 'description' => $menus[$row->area]['title']];
                if (!in_array($command, $want[$row->phone], true)) {
                    $want[$row->phone][] = $command;
                }
            }
            $rows->close();
        }
        $had = json_decode((string)get_config(self::COMPONENT, self::CHATS), true);
        $had = is_array($had) ? $had : [];
        $now = [];
        $counts = ['set' => 0, 'removed' => 0];
        foreach ($want as $address => $commands) {
            $hash = sha1(json_encode($commands));
            if (($had[$address] ?? '') !== $hash) {
                try {
                    $api->set_chat_commands(telegram::chat($address), $commands);
                    $counts['set']++;
                } catch (api_exception $e) {
                    debugging('Marandu: ' . $e->getMessage(), DEBUG_DEVELOPER);
                    continue;
                }
            }
            $now[$address] = $hash;
        }
        foreach (array_diff_key($had, $want) as $address => $hash) {
            try {
                $api->set_chat_commands(telegram::chat($address), []);
                $counts['removed']++;
            } catch (api_exception $e) {
                // A chat that blocked the bot has no menu to put back.
                debugging('Marandu: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        set_config(self::CHATS, json_encode($now), self::COMPONENT);
        return $counts;
    }

    /**
     * The menus of the areas a chat is joined to.
     *
     * @param string $address The chat, as Marandu keeps it.
     * @return array By area.
     */
    private static function of(string $address): array {
        global $DB;
        $menus = self::menus();
        $contact = $menus ? self::contact($address) : null;
        if (!$contact) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($menus), SQL_PARAMS_NAMED);
        $areas = $DB->get_fieldset_select(
            consent::LINKS,
            'DISTINCT area',
            "component = :component AND contactid = :contactid AND area $in",
            $params + ['component' => self::COMPONENT, 'contactid' => $contact->id]
        );
        return array_intersect_key($menus, array_flip($areas));
    }

    /**
     * The items of an area a chat is joined to, the newest first.
     *
     * @param int $contactid The chat.
     * @param string $area The area.
     * @return int[]
     */
    private static function items(int $contactid, string $area): array {
        global $DB;
        $links = $DB->get_records(
            consent::LINKS,
            ['component' => self::COMPONENT, 'area' => $area, 'contactid' => $contactid],
            'timeclaimed DESC, id DESC',
            'id, itemid'
        );
        return array_values(array_unique(array_map(fn($link) => (int)$link->itemid, $links)));
    }

    /**
     * A chat of Telegram, as Marandu keeps it.
     *
     * @param string $address The chat.
     * @return \stdClass|null
     */
    private static function contact(string $address): ?\stdClass {
        global $DB;
        return $DB->get_record(consent::CONTACTS, ['phone' => $address]) ?: null;
    }

    /**
     * A menu, as a message with its buttons; with a photo, as the photo with its text below. The photo goes up once for
     * each bot, and again only if it changes: the next ones go by the id Telegram gave it, in the answer to the webhook.
     *
     * @param string $address The chat.
     * @param array $menu The menu.
     * @param telegram_api|null $api The bot, to upload the photo the first time; without it, the menu goes without photo.
     * @return array|false The answer, as a method of the Bot API; false if it went already, uploading its photo.
     */
    private static function show(string $address, array $menu, ?telegram_api $api = null): array|false {
        $chat = telegram::chat($address);
        $bytes = !empty($menu['photo']) && $api ? self::photo((string)$menu['photo']) : null;
        if ($bytes !== null) {
            $fileid = $api->photo_id_of($bytes);
            if ($fileid !== null) {
                $answer = ['method' => 'sendPhoto', 'chat_id' => $chat, 'photo' => $fileid, 'caption' => $menu['text'],
                    'reply_markup' => ['inline_keyboard' => $menu['buttons']]];
                $bold = telegram_api::bold_first($menu['text']);
                return $bold ? $answer + ['caption_entities' => $bold] : $answer;
            }
            try {
                $api->send_photo($chat, $bytes, $menu['text'], ['inline_keyboard' => $menu['buttons']], true);
                return false;
            } catch (api_exception $e) {
                // The menu goes as text, as without photo.
                debugging('Marandu: the photo of a menu did not go: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        return ['method' => 'sendMessage'] + telegram_api::with_buttons($chat, $menu['text'], $menu['buttons']);
    }

    /**
     * Keeps the photo of the menu of an area in the files of the site, in place of the one it had, or takes it away.
     *
     * @param string $area The area.
     * @param string|null $bytes The photo, a PNG or a JPEG; null for none.
     * @return string The name of its file; empty for none.
     */
    private static function keep_photo(string $area, ?string $bytes): string {
        $fs = get_file_storage();
        $context = \context_system::instance();
        foreach ($fs->get_area_files($context->id, self::COMPONENT, self::PHOTOS, 0, 'id', false) as $file) {
            if (pathinfo($file->get_filename(), PATHINFO_FILENAME) === $area) {
                $file->delete();
            }
        }
        if ($bytes === null) {
            return '';
        }
        $name = $area . ((new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) === 'image/png' ? '.png' : '.jpg');
        $fs->create_file_from_string(['contextid' => $context->id, 'component' => self::COMPONENT, 'filearea' => self::PHOTOS,
            'itemid' => 0, 'filepath' => '/', 'filename' => $name], $bytes);
        return $name;
    }

    /**
     * The photo of a menu.
     *
     * @param string $name The name of its file.
     * @return string|null Its bytes; null if it is not there.
     */
    private static function photo(string $name): ?string {
        $file = get_file_storage()->get_file(\context_system::instance()->id, self::COMPONENT, self::PHOTOS, 0, '/', $name);
        return $file ? $file->get_content() : null;
    }
}
