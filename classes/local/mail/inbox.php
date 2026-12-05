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
 * The answers to the mails of a tool with an address of its own, read from its mailbox by IMAP every few minutes, only
 * reading: whoever reads that mailbox sees them as new still. Each one is kept, matched to the last mail of that tool to
 * that address, and told to the tool in <plugin>_marandu_mail_in(array $mail). A mail that came back (a report of
 * delivery, as the relay sends them to that mailbox) is not an answer: it goes to events::returned().
 *
 * A mailbox of what comes back (returns; that of Marandu itself, local_oksigeniamarandu, for the mails from the address of
 * the organization) is often shared with other programs: there only the reports of mails of Marandu (by their Message-ID)
 * are taken, and nothing is kept as an answer. A mailbox may be read in several folders (such as the bin, where a rule of the
 * server sends what arrives), and with the password of the mail of the site, so that it is not kept twice.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inbox {
    /** The answers kept. */
    public const TABLE = 'local_oksigeniamarandu_mailin';

    /** What a tool writes in its lib.php to hear its answers. */
    public const CALLBACK = 'marandu_mail_in';

    /** The most mails read from one mailbox in one pass; the rest, in the next. */
    public const MOST = 200;

    /** How long a mailbox may fail before whoever is told of the limits hears it. */
    public const STOPPED = 30 * MINSECS;

    /** The attachments of the answers, by the id of each. */
    public const FILES = 'mailin';

    /** The most an answer keeps of its attachments; past it, only their names. */
    public const FILESMOST = 25 * 1048576;

    /** How long the attachments of an answer are kept: as the copies of the mails sent. */
    public const FILESKEEP = sent::KEEP;

    /** The plugin. */
    private const C = 'local_oksigeniamarandu';

    /** @var callable|null What the tests give instead of a mailbox: a function of host, user and password. */
    private static $fake = null;

    /**
     * Gives the tests a mailbox of their own, or takes it away (null).
     *
     * @param callable|null $factory
     */
    public static function fake_for_tests(?callable $factory): void {
        self::$fake = $factory;
    }

    /**
     * The mailboxes read, by tool, without their passwords: host, user, since (the day from which it reads), read (when
     * it was last read), error (what went wrong then, or empty), count (the answers kept), folders and sitepass (it
     * enters with the password of the mail of the site) and returns (only what comes back).
     *
     * @return array
     */
    public static function all(): array {
        global $DB;
        $out = [];
        foreach (self::states() as $component => $state) {
            $out[$component] = ['host' => (string)$state['host'], 'user' => (string)$state['user'],
                'since' => (int)$state['since'], 'read' => (int)($state['read'] ?? 0), 'error' => (string)($state['error'] ?? ''),
                'count' => $DB->count_records(self::TABLE, ['component' => $component]), 'folders' => self::folders($state),
                'sitepass' => !empty($state['sitepass']), 'returns' => !empty($state['returns'])];
        }
        return $out;
    }

    /**
     * The folders of a mailbox that are read.
     *
     * @param array $state
     * @return string[]
     */
    private static function folders(array $state): array {
        $folders = array_values(array_filter(array_map('strval', (array)($state['folders'] ?? [])), 'strlen'));
        return $folders ?: [imap_box::INBOX];
    }

    /**
     * Gives a tool a mailbox to read, once it opens: then reads it at once, from that day on.
     *
     * @param string $component
     * @param string $host The server, with its port after a colon, such as imap.example.org:993.
     * @param string $user
     * @param string $password Spaces go out (some show their passwords of applications in groups). Empty, with $sitepass.
     * @param int $since From this day on.
     * @param int|null $now
     * @param string[] $folders The folders read; none, the inbox.
     * @param bool $sitepass It enters with the password of the mail of the site (the same account), read each time and
     *     never kept here.
     * @param bool $returns A mailbox only of what comes back, shared with other programs: only the reports of mails of
     *     Marandu are taken, by their Message-ID; nothing is kept as an answer.
     * @return string What went wrong, or empty: then it is kept and read.
     */
    public static function set(
        string $component,
        string $host,
        string $user,
        string $password,
        int $since,
        ?int $now = null,
        array $folders = [],
        bool $sitepass = false,
        bool $returns = false
    ): string {
        $password = $sitepass ? self::site_password() : preg_replace('/\s+/', '', $password);
        $host = trim($host);
        $user = trim($user);
        if ($component === '' || $host === '' || $user === '' || $password === '') {
            return 'missing';
        }
        $folders = array_values(array_unique(array_filter(array_map('trim', $folders), 'strlen'))) ?: [imap_box::INBOX];
        $box = self::box($host, $user, $password);
        $error = $box->open();
        foreach ($folders as $folder) {
            if ($error === null && !$box->folder($folder)) {
                $error = 'folder ' . $folder;
            }
        }
        $box->close();
        if ($error !== null) {
            return $error;
        }
        $states = self::states();
        $states[$component] = ['host' => $host, 'user' => $user, 'pass' => $sitepass ? '' : \core\encryption::encrypt($password),
            'sitepass' => (int)$sitepass, 'folders' => $folders, 'returns' => (int)$returns,
            'since' => usergetmidnight($since, \core_date::get_server_timezone()), 'validity' => 0, 'lastuid' => 0, 'read' => 0,
            'error' => ''];
        self::keep($states);
        self::read($now, $component);
        return '';
    }

    /**
     * Changes the folders read of a mailbox already kept, with its same server, user and password, once they all open:
     * each folder it read goes on where it stopped, and a new one is read from the day of the mailbox, without taking
     * again what was taken. A folder of all the mail (Gmail's «[Gmail]/All Mail», «[Gmail]/Todos» in Spanish) and the
     * bin keep what a person archives or deletes before it is read.
     *
     * @param string $component
     * @param string[] $folders
     * @param int|null $now
     * @return string What went wrong, or empty: then they are kept and read.
     */
    public static function set_folders(string $component, array $folders, ?int $now = null): string {
        $states = self::states();
        $state = $states[$component] ?? null;
        $folders = array_values(array_unique(array_filter(array_map('trim', $folders), 'strlen')));
        if (!$state || !$folders) {
            return 'missing';
        }
        try {
            $password = !empty($state['sitepass']) ? self::site_password() : \core\encryption::decrypt((string)$state['pass']);
        } catch (\Throwable $e) {
            $password = '';
        }
        if ($password === '') {
            return 'password';
        }
        $box = self::box((string)$state['host'], (string)$state['user'], $password);
        $error = $box->open();
        foreach ($folders as $folder) {
            if ($error === null && !$box->folder($folder)) {
                $error = 'folder ' . $folder;
            }
        }
        $box->close();
        if ($error !== null) {
            return $error;
        }
        $states = self::states();
        $states[$component]['folders'] = $folders;
        self::keep($states);
        self::read($now, $component);
        return '';
    }

    /**
     * Stops reading the mailbox of a tool; what was kept stays.
     *
     * @param string $component
     */
    public static function remove(string $component): void {
        $states = self::states();
        unset($states[$component]);
        self::keep($states);
    }

    /**
     * Reads the mailboxes: what arrived since the last time (the first time, since its day).
     *
     * @param int|null $now
     * @param string $only Only the mailbox of this tool.
     * @return array By tool: how many it kept, or what went wrong.
     */
    public static function read(?int $now = null, string $only = ''): array {
        $now = $now ?? time();
        $out = [];
        foreach (self::states() as $component => $state) {
            if ($only !== '' && $component !== $only) {
                continue;
            }
            try {
                $password = !empty($state['sitepass']) ? self::site_password() : \core\encryption::decrypt((string)$state['pass']);
            } catch (\Throwable $e) {
                $password = '';
            }
            [$count, $error, $state] = self::read_one($component, $state, $password, $now);
            $state['read'] = $now;
            $state['error'] = $error;
            $state = self::watch($component, $state, $now);
            // Kept for each mailbox at once: another may take a while.
            $states = self::states();
            if (isset($states[$component])) {
                $states[$component] = $state;
                self::keep($states);
            }
            $out[$component] = $error !== '' ? $error : $count;
        }
        return $out;
    }

    /**
     * Whoever is told of the limits hears it once when a mailbox has failed for half an hour, and once when it is read
     * again: nobody else looks at it, and the answers would wait unseen.
     *
     * @param string $component
     * @param array $state As read now, with its error.
     * @param int $now
     * @return array The state, with since when it fails and whether that was told.
     */
    private static function watch(string $component, array $state, int $now): array {
        if ($state['error'] === '') {
            if (!empty($state['warned'])) {
                self::warn($component, $state, 'back', $now);
            }
            unset($state['failsince'], $state['warned']);
            return $state;
        }
        $state['failsince'] = (int)($state['failsince'] ?? 0) ?: $now;
        if (empty($state['warned']) && $now - $state['failsince'] >= self::STOPPED) {
            self::warn($component, $state, 'stopped', $now);
            $state['warned'] = $now;
        }
        return $state;
    }

    /**
     * Tells whoever is told of the limits how a mailbox goes.
     *
     * @param string $component
     * @param array $state
     * @param string $what stopped or back.
     * @param int $now
     */
    private static function warn(string $component, array $state, string $what, int $now): void {
        $a = (object)[
            'site' => settings::from()[1],
            'tool' => page::plugin_name($component),
            'user' => $state['user'],
            'error' => $state['error'],
            'since' => userdate((int)($state['failsince'] ?? $now), get_string('strftimedatetimeshort', 'langconfig')),
            'url' => (new \moodle_url('/local/oksigeniamarandu/mail.php', [], 'mrd-senders'))->out(false),
        ];
        foreach (\local_oksigeniamarandu\local\limits::emails() as $email) {
            mailer::warn(
                $email,
                get_string('mail:inbox:' . $what . ':subject', self::C, $a),
                get_string('mail:inbox:' . $what . ':body', self::C, $a),
                get_string('mail:action:mailbox', self::C),
                $now
            );
        }
    }

    /**
     * The answers kept for a tool, the latest first.
     *
     * @param string $component
     * @param int $since Only those that arrived from then on.
     * @param int $limit
     * @return array[] As the tool hears them.
     */
    public static function answers(string $component, int $since = 0, int $limit = 200): array {
        global $DB;
        $rows = $DB->get_records_select(
            self::TABLE,
            'component = :component AND timesent >= :since',
            ['component' => $component, 'since' => $since],
            'timesent DESC, id DESC',
            '*',
            0,
            $limit
        );
        return array_values(array_map(fn($row) => self::mail($row), $rows));
    }

    /**
     * Whether an address is of a machine that nobody may write to: no-reply, do-not-reply and the like, the daemon of
     * the mail and the postmaster.
     *
     * @param string $email
     * @return bool
     */
    public static function noreply(string $email): bool {
        return (bool)preg_match('/^(?:[^@]*(?:no-?reply|do-?not-?reply)[^@]*|mailer-daemon|postmaster)@/i', trim($email));
    }

    /**
     * The text of an answer without what it quotes nor the signature: up to the line that says who wrote what comes
     * below, a quote, or the line that opens a signature («-- » alone, as mail clients write it).
     *
     * @param string $text
     * @return string
     */
    public static function fresh(string $text): string {
        $lines = preg_split('/\R/u', $text);
        $out = [];
        $said = '/(escribió|wrote|a écrit|escreveu|schrieb|ha scritto|kirjoitti)\s*:\s*$/iu';
        foreach ($lines as $i => $line) {
            $plain = trim($line);
            $two = $plain . ' ' . trim($lines[$i + 1] ?? '');
            if (
                strpos($plain, '>') === 0
                || preg_match('/^-- ?$/', $line)
                || preg_match($said, $plain)
                || (preg_match('/^(el|on|le|em|am|il)\s/iu', $plain) && preg_match($said, $two))
                || preg_match('/^-{2,}\s*(original message|mensaje original|forwarded message|mensaje reenviado)/iu', $plain)
                || preg_match('/^_{10,}$/', $plain)
                || ($out && preg_match('/^(de|from)\s*:\s*\S/iu', $plain) && preg_match(
                    '/^(enviado|sent|fecha|date)\s*:/iu',
                    trim($lines[$i + 1] ?? '')
                ))
            ) {
                break;
            }
            $out[] = rtrim($line);
        }
        return trim(implode("\n", $out));
    }

    /**
     * Reads one mailbox.
     *
     * @param string $component
     * @param array $state
     * @param string $password
     * @param int $now
     * @return array [how many it kept, what went wrong or empty, its state]
     */
    private static function read_one(string $component, array $state, string $password, int $now): array {
        if ($password === '') {
            return [0, 'password', $state];
        }
        $box = self::box((string)$state['host'], (string)$state['user'], $password);
        $error = $box->open();
        if ($error !== null) {
            $box->close();
            return [0, $error, $state];
        }
        $count = 0;
        $errors = [];
        // A mailbox of what comes back, shared: only the reports of mails of Marandu.
        $returns = !empty($state['returns']);
        $own = settings::sender($component);
        // What the mailbox sent itself is not fetched: a folder of all the mail (Gmail's) keeps every letter sent too.
        $notfrom = $returns ? (string)(settings::from()[0] ?? '') : (string)($own[0] ?? '');
        $seen = [];
        try {
            foreach (self::folders($state) as $folder) {
                if (!$box->folder($folder)) {
                    $errors[] = 'folder ' . $folder;
                    continue;
                }
                // Where each folder stopped; the inbox of a mailbox read before folders, where it stopped then.
                $mark = $state['marks'][$folder] ?? ($folder === imap_box::INBOX
                    ? ['validity' => (int)($state['validity'] ?? 0), 'lastuid' => (int)($state['lastuid'] ?? 0)]
                    : ['validity' => 0, 'lastuid' => 0]);
                $validity = $box->validity();
                $last = (int)$mark['lastuid'];
                if ($validity !== (int)$mark['validity']) {
                    // The first time, or the server numbered its mails again: from the day on, without what is kept.
                    $uids = $box->since((int)$state['since'], $notfrom);
                    $mark['validity'] = $validity;
                    $last = 0;
                } else {
                    $uids = $box->after($last, $notfrom);
                }
                $uids = array_values(array_unique(array_filter(array_map('intval', $uids), fn($uid) => $uid > $last)));
                sort($uids);
                foreach (array_slice($uids, 0, self::MOST) as $uid) {
                    $mail = $box->message($uid);
                    $mark['lastuid'] = $uid;
                    $id = $mail === null ? '' : (string)$mail['messageid'];
                    if ($mail === null || ($id !== '' && isset($seen[$id]))) {
                        continue;
                    }
                    $seen[$id] = true;
                    if (trim((string)($mail['report'] ?? '')) !== '') {
                        // A mail that came back is not an answer: the address is noted and the tool hears it as a bounce.
                        if ((int)$mail['time'] >= (int)$state['since']) {
                            events::returned(
                                $component,
                                (string)$mail['report'],
                                (string)($mail['returned'] ?? ''),
                                (int)$mail['time'] ?: $now,
                                $now,
                                !$returns
                            );
                        }
                        continue;
                    }
                    // Not an answer: its own mails, or a machine's that nobody may answer (the notices of the provider of
                    // the mailbox, such as Google's alerts of security when it is set up or shared).
                    if ($returns || ($own && $mail['email'] === \core_text::strtolower($own[0])) || self::noreply($mail['email'])) {
                        continue;
                    }
                    $fetch = fn(array $attachment) => method_exists($box, 'attachment')
                        ? $box->attachment($uid, $attachment) : null;
                    if (self::keep_one($component, $mail, (int)$state['since'], $now, $fetch)) {
                        $count++;
                    }
                }
                $state['marks'][$folder] = $mark;
                if ($folder === imap_box::INBOX) {
                    $state['validity'] = $mark['validity'];
                    $state['lastuid'] = $mark['lastuid'];
                }
            }
        } finally {
            $box->close();
        }
        return [$count, implode(', ', $errors), $state];
    }

    /**
     * The password of the mail of the site (its SMTP), for a mailbox of the same account.
     *
     * @return string
     */
    private static function site_password(): string {
        global $CFG;
        return (string)($CFG->smtppass ?? '');
    }

    /**
     * Keeps an answer and tells it to its tool, unless it was kept already or arrived before the day.
     *
     * @param string $component
     * @param array $mail As the mailbox gives it.
     * @param int $since
     * @param int $now
     * @param callable|null $fetch The bytes of each attachment: kept with the answer, for its tool (files()).
     * @return bool Whether it was kept.
     */
    private static function keep_one(string $component, array $mail, int $since, int $now, ?callable $fetch = null): bool {
        global $DB;
        $time = (int)$mail['time'] ?: $now;
        $messageid = \core_text::substr((string)$mail['messageid'], 0, 200);
        if (
            $time < $since
            || ($messageid !== '' && $DB->record_exists(self::TABLE, ['component' => $component, 'messageid' => $messageid]))
        ) {
            return false;
        }
        $email = \core_text::strtolower(trim((string)$mail['email']));
        $full = trim((string)$mail['text']);
        if ($full === '' && trim((string)$mail['html']) !== '') {
            $full = trim(html_to_text((string)$mail['html'], 0, false));
        }
        // The last mail of the tool to that address: what the answer answers, most likely.
        $sent = $DB->get_records_select(
            mailer::TABLE,
            'email = :email AND component = :component AND timesent IS NOT NULL AND timesent <= :time',
            ['email' => $email, 'component' => $component, 'time' => $time + MINSECS],
            'timesent DESC, id DESC',
            'id, ref, userid',
            0,
            1
        );
        $sent = $sent ? reset($sent) : null;
        $row = (object)[
            'component' => $component,
            'messageid' => $messageid === '' ? null : $messageid,
            'email' => \core_text::substr($email, 0, 255),
            'name' => \core_text::substr(trim((string)$mail['name']), 0, 255) ?: null,
            'subject' => \core_text::substr(trim((string)$mail['subject']), 0, 255) ?: null,
            'body' => $full,
            'fresh' => self::fresh($full),
            'files' => $mail['files'] ? json_encode(array_values($mail['files'])) : null,
            'auto' => (int)!empty($mail['auto']),
            'mailid' => $sent ? (int)$sent->id : null,
            'ref' => $sent && $sent->ref !== null ? $sent->ref : null,
            'userid' => $sent && $sent->userid ? (int)$sent->userid : null,
            'timesent' => $time,
            'timecreated' => $now,
        ];
        $row->id = $DB->insert_record(self::TABLE, $row);
        if ($fetch) {
            self::keep_files((int)$row->id, (array)($mail['attachments'] ?? []), $fetch);
        }
        self::tell($component, self::mail($row));
        return true;
    }

    /**
     * Keeps the attachments of an answer, up to FILESMOST together; one that does not come stays as its name.
     *
     * @param int $id The answer.
     * @param array $attachments As the mailbox gives them.
     * @param callable $fetch Their bytes, each.
     */
    private static function keep_files(int $id, array $attachments, callable $fetch): void {
        $fs = get_file_storage();
        $context = \context_system::instance();
        $total = 0;
        foreach ($attachments as $i => $attachment) {
            $size = (int)($attachment['size'] ?? 0);
            if ($total + $size > self::FILESMOST) {
                continue;
            }
            try {
                $data = $fetch($attachment);
            } catch (\Throwable $e) {
                $data = null;
            }
            if (!is_string($data) || $data === '' || $total + strlen($data) > self::FILESMOST) {
                continue;
            }
            $total += strlen($data);
            $name = clean_param((string)($attachment['name'] ?? ''), PARAM_FILE) ?: 'adjunto';
            if ($fs->file_exists($context->id, self::C, self::FILES, $id, '/', $name)) {
                $name = ($i + 1) . '-' . $name;
            }
            $fs->create_file_from_string(['contextid' => $context->id, 'component' => self::C, 'filearea' => self::FILES,
                'itemid' => $id, 'filepath' => '/', 'filename' => $name,
                'mimetype' => (string)($attachment['mime'] ?? '') ?: null], $data);
        }
    }

    /**
     * The attachments of an answer of a tool, with their bytes: name, mime, size and data, as api::mail() takes files.
     *
     * @param string $component Its tool: only its own answers.
     * @param int $id The answer (its id in answers()).
     * @return array[] Empty for an answer of another tool, one without attachments, or before they were kept.
     */
    public static function files(string $component, int $id): array {
        global $DB;
        if (!$DB->record_exists(self::TABLE, ['id' => $id, 'component' => $component])) {
            return [];
        }
        $out = [];
        $files = get_file_storage()->get_area_files(\context_system::instance()->id, self::C, self::FILES, $id, 'id', false);
        foreach ($files as $file) {
            $out[] = ['name' => $file->get_filename(), 'mime' => $file->get_mimetype(), 'size' => (int)$file->get_filesize(),
                'data' => $file->get_content()];
        }
        return $out;
    }

    /**
     * Forgets the attachments of the answers older than FILESKEEP; the answers stay.
     *
     * @param int $now
     */
    public static function forget_files(int $now): void {
        $fs = get_file_storage();
        foreach ($fs->get_area_files(\context_system::instance()->id, self::C, self::FILES, false, 'id', false) as $file) {
            if ($file->get_timecreated() < $now - self::FILESKEEP) {
                $file->delete();
            }
        }
    }

    /**
     * An answer as the tool hears it.
     *
     * @param \stdClass $row
     * @return array id, messageid (without < >), email, name, subject, text (without what it quotes), full, time, ref,
     *     userid, mailid, files (their names) and auto (a machine wrote it, such as an answer of holidays).
     */
    private static function mail(\stdClass $row): array {
        return [
            'id' => (int)$row->id,
            'messageid' => (string)$row->messageid,
            'email' => (string)$row->email,
            'name' => (string)$row->name,
            'subject' => (string)$row->subject,
            'text' => (string)$row->fresh,
            'full' => (string)$row->body,
            'time' => (int)$row->timesent,
            'ref' => (string)$row->ref,
            'userid' => (int)$row->userid,
            'mailid' => (int)$row->mailid,
            'files' => $row->files ? (array)json_decode((string)$row->files, true) : [],
            'auto' => !empty($row->auto),
        ];
    }

    /**
     * Tells an answer to its tool.
     *
     * @param string $component
     * @param array $mail
     */
    private static function tell(string $component, array $mail): void {
        $function = component_callback_exists($component, self::CALLBACK);
        if (!$function) {
            return;
        }
        try {
            $function($mail);
        } catch (\Throwable $e) {
            debugging('Marandu: ' . $component . ' did not take an answer to its mails: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * A mailbox: that of the tests, or one read by IMAP.
     *
     * @param string $host
     * @param string $user
     * @param string $password
     * @return object With open(), validity(), since(), after(), message() and close(), as imap_box.
     */
    private static function box(string $host, string $user, string $password): object {
        return self::$fake ? (self::$fake)($host, $user, $password) : new imap_box($host, $user, $password);
    }

    /**
     * The mailboxes as kept, with their passwords encrypted.
     *
     * @return array
     */
    private static function states(): array {
        $states = json_decode((string)get_config(self::C, 'mailinboxes'), true);
        return is_array($states) ? $states : [];
    }

    /**
     * Keeps the mailboxes.
     *
     * @param array $states
     */
    private static function keep(array $states): void {
        ksort($states);
        set_config('mailinboxes', $states ? json_encode($states) : '', self::C);
    }
}
