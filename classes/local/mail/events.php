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

/**
 * What Mailjet tells of the mails (mailjet.php), and what comes back to a mailbox Marandu reads of the mails sent by the
 * relay (returned()): a mail that came back for good, was blocked or was marked as spam. The
 * address is noted, so that it receives nothing more (or, after spam, no more sends to many), and the plugin whose mail
 * it was hears it; a mail Marandu did not send (the id it carries is not one of its own) goes to every plugin that
 * listens, and each knows its own.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class events {
    /**
     * Takes the events of a call of Mailjet.
     *
     * @param array[] $events As Mailjet posts them: event, email, time, CustomID, hard_bounce, error_related_to, error,
     *     comment, source.
     * @param int $now
     * @return int How many were taken.
     */
    public static function take(array $events, int $now): int {
        global $DB;
        $taken = 0;
        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }
            $what = (string)($event['event'] ?? '');
            $email = \core_text::strtolower(trim((string)($event['email'] ?? '')));
            if (!in_array($what, mailjet_api::EVENTS, true) || !validate_email($email)) {
                continue;
            }
            $said = trim(implode(' ', array_filter([
                (string)($event['error_related_to'] ?? ''),
                (string)($event['error'] ?? ''),
                (string)($event['comment'] ?? ''),
                $what === 'spam' ? (string)($event['source'] ?? '') : '',
            ])));
            // A bounce that may pass is tried again by Mailjet; a mail blocked as a repeat in a send is not the address.
            $soft = $what === 'bounce' && empty($event['hard_bounce']);
            if ($soft || ($what === 'blocked' && stripos($said, 'duplicate') !== false)) {
                continue;
            }
            $time = (int)($event['time'] ?? 0) ?: $now;
            $row = null;
            if (preg_match('/^mrd-(\d+)$/', (string)($event['CustomID'] ?? ''), $match)) {
                $row = $DB->get_record(mailer::TABLE, ['id' => (int)$match[1]], 'id, component, ref, email, status');
            }
            if ($what !== 'spam' && self::sender_refused($said)) {
                // Refused for who sent it (its signature, DMARC, a policy), not for the address: the mail did not arrive,
                // but the address receives as before, and the tool sends it again by another way if it wants.
                if ($row) {
                    $DB->update_record(mailer::TABLE, (object)['id' => $row->id, 'status' => 'failed',
                        'error' => \core_text::substr($what . ': ' . $said, 0, 250)]);
                }
                continue;
            }
            if ($row && $what !== 'spam') {
                $DB->update_record(mailer::TABLE, (object)['id' => $row->id, 'status' => 'failed',
                    'error' => \core_text::substr($what . ': ' . $said, 0, 250)]);
            }
            self::note($email, $what, $said, $row ? (string)$row->component : '', $now);
            mailer::tell($row ? (string)$row->component : '', $email, $what, $said, $row ? (string)$row->ref : '', $time);
            $taken++;
        }
        return $taken;
    }

    /**
     * Takes what came back to a mailbox Marandu reads (a report of delivery, RFC 3464) of a mail sent by the relay: each
     * address that failed for good is noted, so that it receives nothing more, and the tool hears it as a bounce. What
     * failed for a while, or was only delayed, is left: the server tries it again.
     *
     * @param string $component The tool whose mailbox it is.
     * @param string $report The part message/delivery-status.
     * @param string $headers The headers of the mail that came back, if the report brings them.
     * @param int $time When it came back.
     * @param int $now
     * @param bool $byaddress Without the id of the mail in its Message-ID, the last mail of the tool to that address; false
     *     in a mailbox other programs share, where what has not the id of Marandu is not of Marandu.
     * @return int How many addresses were taken.
     */
    public static function returned(
        string $component,
        string $report,
        string $headers,
        int $time,
        int $now,
        bool $byaddress = true
    ): int {
        global $DB;
        $row = null;
        $pattern = '/^message-id:\s*<?mrd-(\d+)\.[a-z0-9]+\.' . mailer::site_mark() . '@/im';
        if (preg_match($pattern, self::unfold($headers), $match)) {
            $row = $DB->get_record(mailer::TABLE, ['id' => (int)$match[1]], 'id, component, ref, email, status');
        }
        if (!$row && !$byaddress) {
            return 0;
        }
        $taken = 0;
        foreach (self::failures($report) as $failure) {
            $email = $failure['email'];
            $mine = $row && $row->email === $email ? $row : null;
            if (!$mine && !$byaddress) {
                continue;
            }
            if (!$mine) {
                // Without the id of the mail: the last one of the tool to that address.
                $last = $DB->get_records_select(
                    mailer::TABLE,
                    'email = :email AND component = :component AND timesent IS NOT NULL AND timesent <= :time',
                    ['email' => $email, 'component' => $component, 'time' => $time + MINSECS],
                    'timesent DESC, id DESC',
                    'id, component, ref, email, status',
                    0,
                    1
                );
                $mine = $last ? reset($last) : null;
            }
            if ($mine && $mine->status === 'failed') {
                // Told already: the same report, found again in another folder (a mail archived, deleted or in all the
                // mail), says nothing new.
                continue;
            }
            $said = trim($failure['status'] . ' ' . $failure['said']);
            if (self::sender_refused($said)) {
                // Refused for who sent it, not for the address: the mail did not arrive, and its tool hears that it failed;
                // the address receives as before.
                if ($mine) {
                    $DB->update_record(mailer::TABLE, (object)['id' => $mine->id, 'status' => 'failed',
                        'error' => \core_text::substr('refused: ' . $said, 0, 250)]);
                    $tool = $mine->component !== null ? (string)$mine->component : $component;
                    mailer::tell($tool, $email, 'failed', 'refused: ' . $said, (string)$mine->ref, $time);
                    $taken++;
                }
                continue;
            }
            $tool = $mine && $mine->component !== null ? (string)$mine->component : $component;
            if (!self::address_bad($failure['status'])) {
                // This mail did not arrive, but the address is good (a mailbox full, a mail too big): the tool hears that
                // it failed, and the address receives as before.
                if ($mine) {
                    $DB->update_record(mailer::TABLE, (object)['id' => $mine->id, 'status' => 'failed',
                        'error' => \core_text::substr('failed: ' . $said, 0, 250)]);
                }
                mailer::tell($tool, $email, 'failed', $said, $mine ? (string)$mine->ref : '', $time);
                $taken++;
                continue;
            }
            if ($mine) {
                $DB->update_record(mailer::TABLE, (object)['id' => $mine->id, 'status' => 'failed',
                    'error' => \core_text::substr('bounce: ' . $said, 0, 250)]);
            }
            self::note($email, 'bounce', $said, $tool, $now);
            mailer::tell($tool, $email, 'bounce', $said, $mine ? (string)$mine->ref : '', $time);
            $taken++;
        }
        return $taken;
    }

    /**
     * The addresses a report of delivery says failed for good (Action: failed, or a status 5.x.x).
     *
     * @param string $report
     * @return array[] Each with email, status (such as 5.1.1) and said (what the server of the address said).
     */
    public static function failures(string $report): array {
        $out = [];
        foreach (preg_split('/\R\s*\R/', trim(self::unfold($report))) as $block) {
            $fields = [];
            foreach (preg_split('/\R/', $block) as $line) {
                if (preg_match('/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $match)) {
                    $fields[\core_text::strtolower($match[1])] = trim($match[2]);
                }
            }
            $recipient = $fields['final-recipient'] ?? ($fields['original-recipient'] ?? '');
            $email = \core_text::strtolower(trim(strpos($recipient, ';') !== false
                ? substr($recipient, strpos($recipient, ';') + 1) : $recipient, " \t<>"));
            $status = preg_match('/\d\.\d{1,3}\.\d{1,3}/', $fields['status'] ?? '', $match) ? $match[0] : '';
            $action = \core_text::strtolower($fields['action'] ?? '');
            if (!validate_email($email) || ($action !== 'failed' && $action !== '') || strpos($status, '5.') !== 0) {
                continue;
            }
            $said = (string)($fields['diagnostic-code'] ?? '');
            $said = trim(strpos($said, ';') !== false ? substr($said, strpos($said, ';') + 1) : $said);
            $out[$email] = ['email' => $email, 'status' => $status, 'said' => \core_text::substr($said, 0, 200)];
        }
        return array_values($out);
    }

    /**
     * Whether a status that failed for good says the address is bad: not a mailbox that is full (5.2.2), nor what is of
     * the system or of the mail itself (5.3.x, a mail too big; 5.6.x, its content).
     *
     * @param string $status Such as 5.1.1.
     * @return bool
     */
    public static function address_bad(string $status): bool {
        return $status !== '5.2.2' && strpos($status, '5.3.') !== 0 && strpos($status, '5.6.') !== 0;
    }

    /**
     * Whether what the server said refuses the sender, not the address: authentication (DKIM, SPF, DMARC) or a policy,
     * such as a mail Mailjet lets go once its signature is gone from the domain.
     *
     * @param string $said
     * @return bool
     */
    public static function sender_refused(string $said): bool {
        return (bool)preg_match('/dmarc|dkim|\bspf\b|policy|authenticat|unauthenticated|\b5\.7\.(1|2[0-9]|7)\b/i', $said);
    }

    /**
     * Headers with their folded lines put back on one.
     *
     * @param string $text
     * @return string
     */
    private static function unfold(string $text): string {
        return preg_replace('/\R[ \t]+/', ' ', $text);
    }

    /**
     * What an address is, for the mails: whether it came back, was blocked or marked a mail as spam, and when.
     *
     * @param string $email
     * @return array|null event, reason, component and time; null if it receives as any.
     */
    public static function state(string $email): ?array {
        global $DB;
        $row = $DB->get_record(mailer::BAD, ['email' => \core_text::strtolower(trim($email))]);
        return $row ? ['event' => $row->event, 'reason' => (string)$row->reason, 'component' => (string)$row->component,
            'time' => (int)$row->timemodified] : null;
    }

    /**
     * An address receives again, as a person decided (it was written wrong and is right now, or the mailbox is back).
     *
     * @param string $email
     * @return bool Whether it was noted.
     */
    public static function forget(string $email): bool {
        global $DB;
        $email = \core_text::strtolower(trim($email));
        if (!$DB->record_exists(mailer::BAD, ['email' => $email])) {
            return false;
        }
        $DB->delete_records(mailer::BAD, ['email' => $email]);
        return true;
    }

    /**
     * Notes what an address is now: a bounce or a block is not undone by a mark of spam, which is the lighter.
     *
     * @param string $email
     * @param string $event
     * @param string $said
     * @param string $component
     * @param int $now
     */
    private static function note(string $email, string $event, string $said, string $component, int $now): void {
        global $DB;
        $said = \core_text::substr(clean_param($said, PARAM_TEXT), 0, 250);
        $row = $DB->get_record(mailer::BAD, ['email' => $email]);
        if (!$row) {
            $DB->insert_record(mailer::BAD, (object)['email' => $email, 'event' => $event, 'reason' => $said,
                'component' => $component ?: null, 'timecreated' => $now, 'timemodified' => $now]);
        } else if ($event !== 'spam' || $row->event === 'spam') {
            $DB->update_record(mailer::BAD, (object)['id' => $row->id, 'event' => $event, 'reason' => $said,
                'component' => $component ?: $row->component, 'timemodified' => $now]);
        }
    }
}
