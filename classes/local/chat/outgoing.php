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

namespace local_oksigeniamarandu\local\chat;

/**
 * What a person of the team answers in a conversation, told to the plugins that listen: each one with the callback
 * <plugin>_marandu_chat_out(string $phone, string $text, int $time, string $url, int $messageid, int $userid,
 * string $template): void in its lib.php. The same way as what the contact writes (incoming): once for each new message
 * the index sees, not what was brought in from a phone, nor what is older than a day. Written from Moodle or in
 * Chatwoot, or from the app of WhatsApp Business of the number; not the notes, nor what a bot or Chatwoot writes on its
 * own. The user is who wrote it from Moodle, or the user with the email of the person of the account who wrote it, or 0.
 * The template is the name of the approved message a person sent once the 24 hours were over, or empty for a free text.
 * A function that takes fewer arguments gets the first ones.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class outgoing extends incoming {
    /** The callback. */
    public const CALLBACK = 'marandu_chat_out';

    /**
     * What the plugins are told of a message: its text, its time, its id, its user and its template; null if it is not
     * an answer of a person.
     *
     * @param array $message The message, as Chatwoot gives it.
     * @param array $context Who wrote the messages from Moodle and with which approved message.
     * @return array|null
     */
    protected static function arguments(array $message, array $context): ?array {
        if (message::kind($message) !== 'outgoing') {
            return null;
        }
        $id = (int)($message['id'] ?? 0);
        $text = (string)($message['content'] ?? '');
        // The signature on top is who wrote it, not what was said.
        if (preg_match('/^\*([^*\n]{1,80})\*\n/u', $text, $match)) {
            $text = (string)substr($text, strlen($match[0]));
        }
        $text = trim(message::plain_text($text));
        if ($text === '') {
            // A file without words: its names.
            $names = [];
            foreach (array_values($message['attachments'] ?? []) as $attachment) {
                $url = (string)($attachment['data_url'] ?? '');
                if ($url !== '') {
                    $names[] = rawurldecode(basename((string)parse_url($url, PHP_URL_PATH)));
                }
            }
            $text = implode(', ', array_filter($names, 'strlen'));
        }
        if ($text === '') {
            return null;
        }
        $userid = (int)($context['authors'][$id] ?? 0);
        if (!$userid && empty($message['content_attributes']['external_echo'])) {
            $userid = self::user_of((int)($message['sender_id'] ?? $message['sender']['id'] ?? 0));
        }
        $template = (string)($message['additional_attributes']['template_params']['name'] ?? '')
            ?: (string)($context['templates'][$id] ?? '');
        return [$text, (int)($message['created_at'] ?? 0), $id, $userid, $template];
    }

    /**
     * Who wrote the messages from Moodle, and with which approved message: Chatwoot does not keep either.
     *
     * @param array $messages The messages.
     * @return array
     */
    protected static function context(array $messages): array {
        $ids = array_column($messages, 'id');
        return ['authors' => message::authors($ids), 'templates' => message::templates($ids)];
    }

    /**
     * The user of Moodle of a person of the account, by their email; 0 if there is none or the account does not answer.
     *
     * @param int $agentid The person.
     * @return int
     */
    private static function user_of(int $agentid): int {
        if (!$agentid) {
            return 0;
        }
        try {
            $agent = directory::agent($agentid);
        } catch (\moodle_exception $e) {
            return 0;
        }
        $user = $agent ? notify::user_of($agent) : null;
        return $user ? (int)$user->id : 0;
    }
}
