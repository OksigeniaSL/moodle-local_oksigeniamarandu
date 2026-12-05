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

namespace local_oksigeniamarandu\local\mail;

use local_oksigeniamarandu\local\limits;

/**
 * Whoever is told of the limits hears when the mail of the tools does not go, once each time: when the oldest mail
 * that keeps failing has waited half an hour, when mails are given up, and when nothing waits failing any more and the
 * mail goes again. By the mail of the site, which does not need the relay that fails, and by Telegram to whoever of
 * them joined it; as the mailboxes are watched (inbox::watch()).
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class relaywatch {
    /** How long the oldest mail that keeps failing waits before it is told. */
    public const STUCK = 30 * MINSECS;

    /** The component. */
    private const C = 'local_oksigeniamarandu';

    /** Where the state is kept: since, warned, gaveup, toldgaveup and error. */
    private const KEY = 'relaywatch';

    /**
     * After a pass of the line: what it sent and what it gave up.
     *
     * @param int $now
     * @param int $went Mails that went in it.
     * @param int $gaveup Mails given up in it.
     */
    public static function pass(int $now, int $went, int $gaveup): void {
        global $DB;
        $state = self::state();
        $state['gaveup'] = (int)($state['gaveup'] ?? 0) + $gaveup;
        $stuck = $DB->get_record_sql(
            "SELECT COUNT(1) AS n, MIN(timequeued) AS since
               FROM {" . mailer::TABLE . "}
              WHERE status = 'queued' AND waiting = 'retry'"
        );
        $waiting = (int)$stuck->n;
        $error = self::last_error() ?: (string)($state['error'] ?? '');
        if ($error !== '') {
            $state['error'] = $error;
        }
        if (!empty($state['warned'])) {
            if (!$waiting && ($went > 0 || self::went_since((int)$state['warned']))) {
                self::tell('back', $state, 0, $now);
                self::keep([]);
                return;
            }
            if ($state['gaveup'] > 0 && empty($state['toldgaveup'])) {
                self::tell('gaveup', $state, $waiting, $now);
                $state['toldgaveup'] = $now;
            }
            self::keep($state);
            return;
        }
        if ($waiting && $now - (int)$stuck->since >= self::STUCK) {
            $state['since'] = (int)$stuck->since;
            self::tell('stuck', $state, $waiting, $now);
            $state['warned'] = $now;
            if ($state['gaveup'] > 0) {
                self::tell('gaveup', $state, $waiting, $now);
                $state['toldgaveup'] = $now;
            }
            self::keep($state);
            return;
        }
        // Nothing told yet: what fails for a moment is not told, and what was given up with nothing waiting is forgotten.
        self::keep($waiting ? $state : []);
    }

    /**
     * The state kept.
     *
     * @return array
     */
    public static function state(): array {
        $state = json_decode((string)get_config(self::C, self::KEY), true);
        return is_array($state) ? $state : [];
    }

    /**
     * Who hears it: the addresses of the limits, or the administrators of the site who read their mail when there are
     * none.
     *
     * @return string[]
     */
    public static function emails(): array {
        $emails = limits::emails();
        if (!$emails) {
            // Without the accounts nobody reads: suspended, or that cannot log in (that of the server).
            $admins = array_filter(get_admins(), fn($user) => !$user->suspended && $user->auth !== 'nologin');
            $emails = array_values(array_filter(array_map(fn($user) => (string)$user->email, $admins), 'validate_email'));
        }
        return array_values(array_unique(array_map(fn($email) => \core_text::strtolower($email), $emails)));
    }

    /**
     * Tells it.
     *
     * @param string $what stuck, gaveup or back.
     * @param array $state
     * @param int $waiting Mails that wait failing now.
     * @param int $now
     */
    private static function tell(string $what, array $state, int $waiting, int $now): void {
        global $DB;
        $format = get_string('strftimedatetimeshort', 'langconfig');
        $key = 'mail:relay:' . $what . ($what === 'back' && !empty($state['gaveup']) ? 'lost' : '');
        // Where to look: what waits, what did not go, or all.
        $state['url'] = (new \moodle_url('/local/oksigeniamarandu/sent.php', array_filter([
            'state' => $what === 'stuck' ? 'queued' : ($what === 'back' && empty($state['gaveup']) ? '' : 'failed'),
        ])))->out(false);
        $a = (object)[
            'site' => settings::from()[1] ?: format_string(get_site()->fullname),
            'since' => userdate((int)($state['since'] ?? $now), $format),
            'now' => userdate($now, $format),
            'count' => $waiting,
            'gaveup' => (int)($state['gaveup'] ?? 0),
            'error' => \core_text::substr(trim((string)($state['error'] ?? '')), 0, 200) ?: '-',
            'url' => $state['url'],
        ];
        $subject = get_string($key . ':subject', self::C, $a);
        $text = get_string($key . ':body', self::C, $a);
        $url = new \moodle_url($state['url']);
        foreach (self::emails() as $email) {
            // By the mail of the site: the relay is what fails.
            mailer::warn($email, $subject, $text, get_string('mail:action:sent', self::C), $now, true);
            $users = $DB->get_records_select(
                'user',
                'LOWER(email) = :email AND deleted = 0 AND suspended = 0',
                ['email' => $email],
                '',
                'id'
            );
            foreach ($users as $user) {
                try {
                    \local_oksigeniamarandu\api::notify(
                        self::C,
                        'mailstop',
                        [$subject . '. ' . $text],
                        $url,
                        0,
                        (int)$user->id,
                        true,
                        DAYSECS,
                        [],
                        '',
                        '',
                        'telegram'
                    );
                } catch (\Throwable $e) {
                    $said = 'Marandu: the notice of the mail that does not go did not leave by Telegram: ' . $e->getMessage();
                    debugging($said, DEBUG_DEVELOPER);
                }
            }
        }
    }

    /**
     * What the newest mail that keeps failing said.
     *
     * @return string
     */
    private static function last_error(): string {
        global $DB;
        $rows = $DB->get_records_select(
            mailer::TABLE,
            "status = 'queued' AND waiting = 'retry' AND error IS NOT NULL",
            null,
            'timeretry DESC, id DESC',
            'id, error',
            0,
            1
        );
        return $rows ? trim(preg_replace('/\s+/', ' ', (string)reset($rows)->error)) : '';
    }

    /**
     * Whether a mail went by the relay since a time.
     *
     * @param int $since
     * @return bool
     */
    private static function went_since(int $since): bool {
        global $DB;
        return $DB->record_exists_select(
            mailer::TABLE,
            "way = 'relay' AND timesent >= :since AND (status = 'sent' OR error LIKE 'bounce:%' OR error LIKE 'failed:%')",
            ['since' => $since]
        );
    }

    /**
     * Keeps the state.
     *
     * @param array $state
     */
    private static function keep(array $state): void {
        set_config(self::KEY, $state ? json_encode($state) : '', self::C);
    }
}
