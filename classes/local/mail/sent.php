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
 * «Mail sent»: every mail of the tools in one place, each as it went. Its copy (subject, HTML, text, pictures and
 * attachments) is kept KEEP days, compressed, with each picture or attachment kept once however many mails carry it;
 * its line (when, tool, address, subject and what became of it) is kept always. The mails a tool sends by itself, or a
 * program outside the platform, are noted here too (log()).
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sent {
    /** The pictures and attachments of the copies. */
    public const AREA = 'mailsent';

    /** How long the copy of a mail is kept. */
    public const KEEP = 90 * DAYSECS;

    /** A mail that has not come back in a day: the server of its address took it. */
    public const QUIET = DAYSECS;

    /** The way of a mail a tool sent by itself. */
    public const OWN = 'own';

    /** What may become of a mail, as the page says it. */
    public const STATES = ['queued', 'sent', 'delivered', 'bounced', 'failed'];

    /** Lines on each page of the list. */
    public const PERPAGE = 50;

    /** What a tool says of a mail it sent by itself, and how it is kept. */
    private const SAID = ['bounced' => 'bounce', 'returned' => 'failed', 'refused' => 'refused', 'failed' => ''];

    /** The component. */
    private const C = 'local_oksigeniamarandu';

    /**
     * The copy of a mail as it went, to keep in its line.
     *
     * @param array $letter As the line takes it: subject, html, text, images (cid, name, mime, data), files (name, mime,
     *     data) and replyto.
     * @param array $sent What only the way knew: from, fromname, replyto, bcc, copyto (whom a copy apart went to).
     * @return string
     */
    public static function copy(array $letter, array $sent = []): string {
        $images = [];
        foreach ((array)($letter['images'] ?? []) as $image) {
            if (isset($image['data'])) {
                $images[] = ['cid' => (string)$image['cid'], 'name' => (string)$image['name'], 'mime' => (string)$image['mime'],
                    'file' => self::keep((string)$image['data'], (string)$image['name'])];
            }
        }
        $files = [];
        foreach ((array)($letter['files'] ?? []) as $file) {
            if (isset($file['data'])) {
                $files[] = ['name' => (string)$file['name'], 'mime' => (string)$file['mime'], 'size' => strlen($file['data']),
                    'file' => self::keep((string)$file['data'], (string)$file['name'])];
            }
        }
        $copy = [
            'subject' => (string)($letter['subject'] ?? ''),
            'html' => (string)($letter['html'] ?? ''),
            'text' => (string)($letter['text'] ?? ''),
            'from' => (string)($sent['from'] ?? ''),
            'fromname' => (string)($sent['fromname'] ?? ''),
            'replyto' => (string)($sent['replyto'] ?? ($letter['replyto'] ?? '')),
            'bcc' => (string)($sent['bcc'] ?? ''),
            'copyto' => (string)($sent['copyto'] ?? ''),
            'images' => $images,
            'files' => $files,
        ];
        // Compressed and encrypted with the key of the site: a mail may carry the link and the PIN of a family.
        return json_encode(['copy' => 2, 'e' => \core\encryption::encrypt(gzdeflate(json_encode($copy), 6))]);
    }

    /**
     * The copy of a mail, or what waits of it, or null when there is none any more.
     *
     * @param \stdClass $row
     * @return array|null subject, html, text, from, fromname, replyto, bcc, copyto, images (cid, name, mime, file) and files
     *     (name, mime, size, file).
     */
    public static function read(\stdClass $row): ?array {
        $payload = json_decode((string)$row->payload, true);
        if (!is_array($payload)) {
            return null;
        }
        if (!empty($payload['copy'])) {
            try {
                $packed = isset($payload['e']) ? \core\encryption::decrypt((string)$payload['e'])
                    : (string)base64_decode((string)($payload['z'] ?? ''));
            } catch (\Throwable $e) {
                return null;
            }
            $json = @gzinflate($packed);
            $copy = $json === false ? null : json_decode($json, true);
            return is_array($copy) ? $copy : null;
        }
        // A mail that waits: as the line keeps it, with its pictures and attachments by their names.
        return [
            'subject' => (string)($payload['subject'] ?? $row->subject), 'html' => (string)($payload['html'] ?? ''),
            'text' => (string)($payload['text'] ?? ''), 'from' => '', 'fromname' => '',
            'replyto' => (string)($payload['replyto'] ?? ''), 'bcc' => '', 'copyto' => '',
            'images' => array_values((array)($payload['images'] ?? [])),
            'files' => array_map(fn($file) => (array)$file + ['size' => 0], array_values((array)($payload['files'] ?? []))),
        ];
    }

    /**
     * What a picture or an attachment of a copy is, by the name it is kept with.
     *
     * @param string $name
     * @return \stored_file|null
     */
    public static function file(string $name): ?\stored_file {
        $fs = get_file_storage();
        $context = \context_system::instance();
        $name = clean_param($name, PARAM_FILE);
        foreach ([self::AREA, mailer::FILEAREA] as $area) {
            $file = $name === '' ? null : $fs->get_file($context->id, self::C, $area, 0, '/', $name);
            if ($file) {
                return $file;
            }
        }
        return null;
    }

    /**
     * What became of a mail: queued, sent (the way took it, a day not over), delivered (a day without coming back),
     * bounced (it came back: bounce, the address does not receive; failed, it does, as a mailbox full; refused, for who
     * sent it) or failed (it did not go).
     *
     * @param \stdClass $row
     * @param int $now
     * @return array [state, kind, what the other side or the way said]
     */
    public static function state(\stdClass $row, int $now): array {
        if ($row->status === 'queued') {
            return ['queued', (string)$row->waiting, ''];
        }
        $error = trim((string)$row->error);
        if ($row->status === 'failed') {
            if (preg_match('/^(bounce|failed|refused|blocked):\s*(.*)$/s', $error, $match)) {
                return ['bounced', $match[1], trim($match[2])];
            }
            return ['failed', '', $error];
        }
        return [(int)$row->timesent <= $now - self::QUIET ? 'delivered' : 'sent', '', ''];
    }

    /**
     * The lines of the list as the page asks for them, newest first, with how many there are in each state and of each
     * tool for the rest of what is asked.
     *
     * @param array $filter q (a name, an address or words of the subject), tool, state, from and to (days), page.
     * @param int $now
     * @return array rows, total, states (state => count) and tools (component => count).
     */
    public static function search(array $filter, int $now): array {
        global $DB;
        $table = '{' . mailer::TABLE . '}';
        [$where, $params] = self::where($filter, $now);
        $states = array_fill_keys(self::STATES, 0);
        // How many in each state, for the rest of what is asked: each line said once, then counted.
        [$nostate, $nostateparams] = self::where(['state' => ''] + $filter, $now);
        $rows = $DB->get_records_sql_menu(
            "SELECT s.state, COUNT(1)
               FROM (SELECT " . self::state_sql() . " AS state FROM $table WHERE $nostate) s
           GROUP BY s.state",
            $nostateparams + ['quiet' => $now - self::QUIET]
        );
        foreach ($rows as $state => $count) {
            $states[$state] = (int)$count;
        }
        [$notool, $notoolparams] = self::where(['tool' => ''] + $filter, $now);
        $tools = $DB->get_records_sql_menu(
            "SELECT COALESCE(component, '') AS tool, COUNT(1) FROM $table WHERE $notool GROUP BY COALESCE(component, '')",
            $notoolparams
        );
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM $table WHERE $where", $params);
        $page = max(0, (int)($filter['page'] ?? 0));
        $lines = $DB->get_records_sql(
            "SELECT id, component, ref, userid, email, subject, way, status, waiting, error, timequeued, timesent, messageid
               FROM $table WHERE $where ORDER BY COALESCE(timesent, timequeued) DESC, id DESC",
            $params,
            $page * self::PERPAGE,
            self::PERPAGE
        );
        return ['rows' => array_values($lines), 'total' => $total, 'states' => $states,
            'tools' => array_map('intval', $tools)];
    }

    /**
     * The names of the people the mails went to: their account, or their record in the families.
     *
     * @param \stdClass[] $rows
     * @return string[] By the id of the mail.
     */
    public static function names(array $rows): array {
        global $DB;
        $names = [];
        $userids = array_unique(array_filter(array_map(fn($row) => (int)$row->userid, $rows)));
        $fields = 'id, ' . implode(', ', \core_user\fields::get_name_fields());
        $users = $userids ? $DB->get_records_list('user', 'id', $userids, '', $fields) : [];
        $emails = array_values(array_unique(array_map(fn($row) => \core_text::strtolower((string)$row->email), $rows)));
        $byemail = [];
        if ($emails && $DB->get_manager()->table_exists('local_oksigeniafamily_adult')) {
            [$in, $params] = $DB->get_in_or_equal($emails);
            $adults = $DB->get_records_select(
                'local_oksigeniafamily_adult',
                'LOWER(email) ' . $in,
                $params,
                'id DESC',
                'id, email, firstname, lastname, usename'
            );
            foreach ($adults as $adult) {
                $call = trim((string)$adult->usename) ?: trim((string)$adult->firstname);
                $byemail[\core_text::strtolower((string)$adult->email)] = trim($call . ' ' . trim((string)$adult->lastname));
            }
        }
        foreach ($rows as $row) {
            $user = $users[(int)$row->userid] ?? null;
            $names[(int)$row->id] = $user ? fullname($user) : ($byemail[\core_text::strtolower((string)$row->email)] ?? '');
        }
        return $names;
    }

    /**
     * Notes a mail a tool sent by itself, or a program outside the platform, with its copy.
     *
     * @param string $component The tool, or the name of the program, such as felicitaciones.
     * @param string $email
     * @param string $subject
     * @param string $html
     * @param string $text
     * @param array $options time, status (sent or failed), error, ref, userid, from, fromname, replyto, bcc, copyto, messageid
     *     (without <>) and files (name, mime and data; with cid, a picture the HTML shows inside).
     * @return int Its id; 0 for an address that is not one.
     */
    public static function log(
        string $component,
        string $email,
        string $subject,
        string $html,
        string $text = '',
        array $options = []
    ): int {
        global $DB;
        $email = \core_text::strtolower(trim($email));
        $component = \core_text::substr(trim($component), 0, 100);
        if (!validate_email($email) || $component === '') {
            return 0;
        }
        $time = (int)($options['time'] ?? 0) ?: time();
        $images = [];
        $files = [];
        foreach ((array)($options['files'] ?? []) as $file) {
            $file = (array)$file;
            if (!isset($file['data']) || !is_string($file['data'])) {
                continue;
            }
            $name = clean_param((string)($file['name'] ?? ''), PARAM_FILE) ?: 'file';
            $one = ['name' => $name, 'mime' => (string)($file['mime'] ?? '') ?: mimeinfo('type', $name), 'data' => $file['data']];
            if (trim((string)($file['cid'] ?? '')) !== '') {
                $images[] = $one + ['cid' => trim((string)$file['cid'], " <>")];
            } else {
                $files[] = $one;
            }
        }
        $failed = ($options['status'] ?? 'sent') === 'failed';
        $messageid = trim((string)($options['messageid'] ?? ''), " <>\t");
        return (int)$DB->insert_record(mailer::TABLE, (object)[
            'component' => $component,
            'ref' => trim((string)($options['ref'] ?? '')) === '' ? null : \core_text::substr((string)$options['ref'], 0, 100),
            'userid' => (int)($options['userid'] ?? 0) ?: null,
            'email' => $email,
            'subject' => \core_text::substr($subject, 0, 255),
            'way' => self::OWN,
            'status' => $failed ? 'failed' : 'sent',
            'bulk' => 0,
            'routine' => 0,
            'error' => $failed ? \core_text::substr((string)($options['error'] ?? ''), 0, 250) : null,
            'payload' => self::copy(['subject' => $subject, 'html' => $html, 'text' => $text, 'images' => $images,
                'files' => $files], ['from' => (string)($options['from'] ?? ''), 'fromname' => (string)($options['fromname'] ?? ''),
                'replyto' => (string)($options['replyto'] ?? ''), 'bcc' => (string)($options['bcc'] ?? ''),
                'copyto' => (string)($options['copyto'] ?? '')]),
            'timequeued' => $time,
            'timesent' => $time,
            'messageid' => $messageid === '' ? null : \core_text::substr($messageid, 0, 255),
        ]);
    }

    /**
     * What became of a mail noted with log(): bounced (the address does not receive), returned (it came back, but the
     * address receives, as a mailbox full), refused (for who sent it) or failed (it did not go).
     *
     * @param string $component Its tool: only its own mails.
     * @param int|string $which Its id, or its Message-ID.
     * @param string $status
     * @param string $reason What the other side said.
     * @return bool Whether it was found.
     */
    public static function log_status(string $component, $which, string $status, string $reason = ''): bool {
        global $DB;
        if (!array_key_exists($status, self::SAID)) {
            return false;
        }
        $conditions = ['component' => \core_text::substr(trim($component), 0, 100), 'way' => self::OWN];
        if (is_int($which) || ctype_digit((string)$which)) {
            $conditions['id'] = (int)$which;
        } else {
            $conditions['messageid'] = trim((string)$which, " <>\t");
        }
        $row = $DB->get_record(mailer::TABLE, $conditions, 'id', IGNORE_MULTIPLE);
        if (!$row) {
            return false;
        }
        $prefix = self::SAID[$status];
        $DB->update_record(mailer::TABLE, (object)['id' => $row->id, 'status' => 'failed',
            'error' => \core_text::substr(($prefix === '' ? '' : $prefix . ': ') . trim($reason), 0, 250)]);
        return true;
    }

    /**
     * Forgets the copies older than KEEP, and the pictures and attachments no copy carried since; the lines stay.
     *
     * @param int $now
     */
    public static function forget(int $now): void {
        global $DB;
        $DB->set_field_select(
            mailer::TABLE,
            'payload',
            null,
            "status <> 'queued' AND payload IS NOT NULL AND COALESCE(timesent, timequeued) < :old",
            ['old' => $now - self::KEEP]
        );
        $fs = get_file_storage();
        foreach ($fs->get_area_files(\context_system::instance()->id, self::C, self::AREA, 0, 'id', false) as $file) {
            if ($file->get_timemodified() < $now - self::KEEP) {
                $file->delete();
            }
        }
    }

    /**
     * Keeps a picture or an attachment of a copy once, however many copies carry it; each one that does keeps it longer.
     *
     * @param string $data
     * @param string $name Its name, for its kind.
     * @return string The name it is kept with.
     */
    private static function keep(string $data, string $name): string {
        $fs = get_file_storage();
        $context = \context_system::instance();
        $ext = preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($name, PATHINFO_EXTENSION))) ?: 'bin';
        $filename = sha1($data) . '.' . $ext;
        $file = $fs->get_file($context->id, self::C, self::AREA, 0, '/', $filename);
        $now = time();
        if (!$file) {
            $fs->create_file_from_string(
                ['contextid' => $context->id, 'component' => self::C, 'filearea' => self::AREA,
                'itemid' => 0, 'filepath' => '/', 'filename' => $filename, 'timecreated' => $now, 'timemodified' => $now],
                $data
            );
        } else if ($file->get_timemodified() < $now - DAYSECS) {
            $file->set_timemodified($now);
        }
        return $filename;
    }

    /**
     * Where the state of a line is said in SQL, as state() says it (with :quiet, the time a day ago).
     *
     * @return string
     */
    private static function state_sql(): string {
        return "CASE WHEN status = 'queued' THEN 'queued'
                     WHEN status = 'sent' AND timesent > :quiet THEN 'sent'
                     WHEN status = 'sent' THEN 'delivered'
                     WHEN error LIKE 'bounce:%' OR error LIKE 'failed:%' OR error LIKE 'refused:%' OR error LIKE 'blocked:%'
                          THEN 'bounced'
                     ELSE 'failed' END";
    }

    /**
     * The conditions of what is asked.
     *
     * @param array $filter As search() takes it.
     * @param int $now
     * @return array [SQL, params]
     */
    private static function where(array $filter, int $now): array {
        global $DB;
        $where = ['1 = 1'];
        $params = [];
        $q = trim((string)($filter['q'] ?? ''));
        if (\core_text::strlen($q) >= 2) {
            $like = '%' . $DB->sql_like_escape($q) . '%';
            $or = [$DB->sql_like('email', ':qemail', false, false), $DB->sql_like('subject', ':qsubject', false, false)];
            $params += ['qemail' => $like, 'qsubject' => $like];
            [$emails, $userids] = self::named($q);
            if ($emails) {
                [$in, $inparams] = $DB->get_in_or_equal($emails, SQL_PARAMS_NAMED, 'qe');
                $or[] = 'LOWER(email) ' . $in;
                $params += $inparams;
            }
            if ($userids) {
                [$in, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'qu');
                $or[] = 'userid ' . $in;
                $params += $inparams;
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
        $tool = trim((string)($filter['tool'] ?? ''));
        if ($tool !== '') {
            $where[] = 'component = :tool';
            $params['tool'] = $tool;
        }
        $from = (int)($filter['from'] ?? 0);
        if ($from) {
            $where[] = 'COALESCE(timesent, timequeued) >= :fromday';
            $params['fromday'] = usergetmidnight($from);
        }
        $to = (int)($filter['to'] ?? 0);
        if ($to) {
            // To the end of that day: the next midnight, however long the day is.
            $where[] = 'COALESCE(timesent, timequeued) < :today';
            $params['today'] = usergetmidnight(usergetmidnight($to) + DAYSECS + HOURSECS);
        }
        $state = (string)($filter['state'] ?? '');
        if (in_array($state, self::STATES, true)) {
            $where[] = self::state_sql() . ' = :state';
            $params += ['state' => $state, 'quiet' => $now - self::QUIET];
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * The addresses and accounts of the people named so: by their account, by their record in the families, or by a
     * child of their family.
     *
     * @param string $q
     * @return array [addresses, user ids]
     */
    private static function named(string $q): array {
        global $DB;
        $like = '%' . $DB->sql_like_escape($q) . '%';
        $full = $DB->sql_fullname('firstname', 'lastname');
        $users = $DB->get_records_select(
            'user',
            'deleted = 0 AND (' . $DB->sql_like($full, ':full', false, false) . ' OR '
                . $DB->sql_like('alternatename', ':alt', false, false) . ')',
            ['full' => $like, 'alt' => $like],
            '',
            'id, email',
            0,
            500
        );
        $emails = array_map(fn($user) => \core_text::strtolower((string)$user->email), $users);
        $dbman = $DB->get_manager();
        if ($dbman->table_exists('local_oksigeniafamily_adult')) {
            $adultname = $DB->sql_concat('firstname', "' '", 'lastname');
            $adults = $DB->get_records_select(
                'local_oksigeniafamily_adult',
                'email IS NOT NULL AND (' . $DB->sql_like($adultname, ':aname', false, false) . ' OR '
                    . $DB->sql_like('usename', ':ause', false, false) . ')',
                ['aname' => $like, 'ause' => $like],
                '',
                'id, email',
                0,
                500
            );
            foreach ($adults as $adult) {
                $emails[] = \core_text::strtolower((string)$adult->email);
            }
            if ($dbman->table_exists('local_oksigeniafamily_child')) {
                $childname = $DB->sql_concat('c.firstname', "' '", 'c.lastname');
                $ofchildren = $DB->get_records_sql(
                    "SELECT a.id, a.email
                       FROM {local_oksigeniafamily_child} c
                       JOIN {local_oksigeniafamily_adult} a ON a.familyid = c.familyid
                      WHERE a.email IS NOT NULL AND " . $DB->sql_like($childname, ':cname', false, false),
                    ['cname' => $like],
                    0,
                    500
                );
                foreach ($ofchildren as $adult) {
                    $emails[] = \core_text::strtolower((string)$adult->email);
                }
            }
        }
        $emails = array_values(array_unique(array_filter($emails, fn($email) => $email !== '')));
        return [array_slice($emails, 0, 1000), array_keys($users)];
    }
}
