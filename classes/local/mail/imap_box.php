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
 * A mailbox read by IMAP, with the client Moodle carries for its incoming mail: only reading, each folder opened with
 * EXAMINE and every part with PEEK, so that nothing is marked as read nor moved, and whoever reads that mailbox (a person,
 * or another program) sees each mail as it was.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class imap_box {
    /** The folder opened first. */
    public const INBOX = 'INBOX';

    /** The files of the client, in the incoming mail of Moodle. */
    private const FILES = ['rcube_charset.php', 'rcube_imap_generic.php', 'rcube_message_header.php', 'rcube_mime.php',
        'rcube_result_index.php', 'rcube_result_thread.php', 'rcube_utils.php'];

    /** @var \rcube_imap_generic|null */
    private $client = null;

    /** @var string The folder open now. */
    private string $folder = self::INBOX;

    /** @var string The server and its port. */
    private string $host;

    /** @var string */
    private string $user;

    /** @var string */
    private string $password;

    /**
     * A mailbox.
     *
     * @param string $host The server, with its port after a colon (993 is SSL; any other, STARTTLS).
     * @param string $user
     * @param string $password
     */
    public function __construct(string $host, string $user, string $password) {
        $this->host = $host;
        $this->user = $user;
        $this->password = $password;
    }

    /**
     * Enters the mailbox and opens its inbox.
     *
     * @return string|null What went wrong, or null.
     */
    public function open(): ?string {
        global $CFG;
        $folder = $CFG->dirroot . '/' . $CFG->admin . '/tool/messageinbound/roundcube/';
        if (!file_exists($folder . 'rcube_imap_generic.php')) {
            return 'noimap';
        }
        foreach (self::FILES as $file) {
            require_once($folder . $file);
        }
        [$host, $port] = array_pad(explode(':', $this->host, 2), 2, '993');
        $port = (int)$port ?: 993;
        $this->client = new \rcube_imap_generic();
        $ok = $this->client->connect($host, $this->user, $this->password, [
            'port' => $port,
            'ssl_mode' => $port === 993 ? 'ssl' : 'tls',
            'auth_type' => 'CHECK',
            'timeout' => 30,
        ]);
        if (!$ok) {
            return trim((string)$this->client->error) ?: 'connect';
        }
        if (!$this->folder(self::INBOX)) {
            return trim((string)$this->client->error) ?: 'inbox';
        }
        return null;
    }

    /**
     * Opens a folder only to read it (EXAMINE, not SELECT): the server changes nothing in it, not even what is new.
     *
     * @param string $name Such as INBOX or [Gmail]/Spam.
     * @return bool Whether it opened.
     */
    public function folder(string $name): bool {
        [$code, $response] = $this->client->execute('EXAMINE', [\rcube_imap_generic::escape($name)]);
        if ($code != \rcube_imap_generic::ERROR_OK) {
            return false;
        }
        // What SELECT would have kept: the number of the folder and how many mails it has; then the client takes it as
        // open, and does not open it again with SELECT to search or fetch.
        $data = [];
        if (preg_match('/\[UIDVALIDITY (\d+)\]/i', (string)$response, $match)) {
            $data['UIDVALIDITY'] = (int)$match[1];
        }
        if (preg_match('/^\* (\d+) EXISTS/mi', (string)$response, $match)) {
            $data['EXISTS'] = (int)$match[1];
        }
        $this->client->data = $data;
        $this->client->selected = $name;
        $this->folder = $name;
        return true;
    }

    /**
     * The number the server gives the inbox: if it changes, the numbers of its mails changed too.
     *
     * @return int
     */
    public function validity(): int {
        return (int)($this->client->data['UIDVALIDITY'] ?? 0);
    }

    /**
     * The mails that arrived from a day on.
     *
     * @param int $time
     * @param string $notfrom Without those from this address: the mails the mailbox sent itself, which a folder of all
     *     the mail keeps too (Gmail's), are not even fetched.
     * @return int[] Their numbers.
     */
    public function since(int $time, string $notfrom = ''): array {
        return $this->search('SINCE ' . date('j-M-Y', $time) . self::not_from($notfrom));
    }

    /**
     * The mails that arrived after one.
     *
     * @param int $uid
     * @param string $notfrom Without those from this address, as in since().
     * @return int[] Their numbers.
     */
    public function after(int $uid, string $notfrom = ''): array {
        $found = $this->search('UID ' . ($uid + 1) . ':*' . self::not_from($notfrom));
        return array_values(array_filter($found, fn($one) => $one > $uid));
    }

    /**
     * The part of a search that leaves out the mails from an address; nothing for one that is not a plain address.
     *
     * @param string $address
     * @return string
     */
    private static function not_from(string $address): string {
        $address = trim($address);
        return preg_match('/^[^\s"\\\\@]+@[^\s"\\\\@]+$/', $address) ? ' NOT FROM "' . $address . '"' : '';
    }

    /**
     * One mail: who writes, its subject, its date, its text, the names of its attachments and whether a machine wrote it;
     * and, when it is a report of delivery of a mail that came back, the report and the headers of that mail.
     *
     * @param int $uid
     * @return array|null uid, messageid, email, name, subject, time, text, html, files (their names), attachments (name,
     *     mime, size, section and encoding: where to fetch each with attachment()), auto, report and returned.
     */
    public function message(int $uid): ?array {
        $headers = $this->client->fetchHeaders($this->folder, $uid, true, true, ['MESSAGE-ID', 'AUTO-SUBMITTED',
            'X-AUTOREPLY', 'X-AUTORESPOND', 'PRECEDENCE']);
        $header = is_array($headers) ? reset($headers) : null;
        if (!$header) {
            return null;
        }
        // The words of the headers decoded here: the helpers of the client need the rest of its framework, which Moodle
        // does not carry.
        [$name, $email] = self::address((string)$header->from);
        $parts = ['text' => '', 'html' => '', 'files' => [], 'attachments' => [], 'report' => '', 'returned' => ''];
        if (is_array($header->bodystructure ?? null)) {
            $this->walk($uid, $header->bodystructure, '', $parts);
        }
        $others = array_change_key_case((array)($header->others ?? []), CASE_LOWER);
        $said = fn(string $name) => \core_text::strtolower(trim(implode(' ', (array)($others[$name] ?? ''))));
        $auto = ($said('auto-submitted') !== '' && $said('auto-submitted') !== 'no') || $said('x-autoreply') !== ''
            || $said('x-autorespond') !== '' || in_array($said('precedence'), ['bulk', 'junk', 'auto_reply', 'list'], true)
            || preg_match('/^(mailer-daemon|postmaster)@/', $email);
        return [
            'uid' => $uid,
            'messageid' => trim((string)($header->messageID ?? ''), " <>\t"),
            'email' => $email,
            'name' => $name,
            'subject' => trim(self::words((string)$header->subject)),
            'time' => (int)($header->timestamp ?? 0),
            'text' => $parts['text'],
            'html' => $parts['html'],
            'files' => $parts['files'],
            'attachments' => $parts['attachments'],
            'auto' => (bool)$auto || $parts['report'] !== '',
            'report' => $parts['report'],
            'returned' => $parts['returned'],
        ];
    }

    /**
     * Leaves the mailbox as it was.
     */
    public function close(): void {
        if ($this->client) {
            $this->client->closeConnection();
            $this->client = null;
        }
    }

    /**
     * The numbers of the mails that match.
     *
     * @param string $criteria
     * @return int[]
     */
    private function search(string $criteria): array {
        $result = $this->client->search($this->folder, $criteria, true);
        return $result ? array_map('intval', $result->get()) : [];
    }

    /**
     * Goes through the parts of a mail: the first text and the first HTML that are not attachments, and the names of
     * the attachments; in a report of delivery, the report and the headers of the mail that came back.
     *
     * @param int $uid
     * @param array $part Its structure, as the server gives it.
     * @param string $section Its number; empty for the whole mail.
     * @param array $parts text, html and files, filled in.
     */
    private function walk(int $uid, array $part, string $section, array &$parts): void {
        if (isset($part[0]) && is_array($part[0])) {
            $i = 0;
            foreach ($part as $child) {
                if (!is_array($child)) {
                    break;
                }
                $i++;
                $this->walk($uid, $child, $section === '' ? (string)$i : $section . '.' . $i, $parts);
            }
            return;
        }
        $section = $section === '' ? '1' : $section;
        $type = \core_text::strtolower((string)($part[0] ?? ''));
        $subtype = \core_text::strtolower((string)($part[1] ?? ''));
        $params = self::params($part[2] ?? []);
        if ($type === 'message' && in_array($subtype, ['delivery-status', 'global-delivery-status'], true)) {
            $parts['report'] .= $this->part($uid, $section, $part, $params);
            return;
        }
        if ($type === 'text' && $subtype === 'rfc822-headers') {
            $parts['returned'] = $parts['returned'] ?: $this->part($uid, $section, $part, $params);
            return;
        }
        if ($type === 'message' && in_array($subtype, ['rfc822', 'global'], true)) {
            // The mail that came back, whole: only its headers.
            $parts['returned'] = $parts['returned'] ?: $this->part($uid, $section . '.HEADER', $part, $params);
            return;
        }
        // A text part carries its lines before its disposition; any other, not.
        $disposition = $type === 'text' ? ($part[9] ?? null) : ($part[8] ?? null);
        $dparams = is_array($disposition) ? self::params($disposition[1] ?? []) : [];
        $name = $dparams['filename'] ?? ($params['name'] ?? '');
        $attached = is_array($disposition) && \core_text::strtolower((string)($disposition[0] ?? '')) === 'attachment';
        if ($name !== '' || $attached) {
            $label = trim(self::words((string)$name)) ?: $type . '/' . $subtype;
            $parts['files'][] = $label;
            $parts['attachments'][] = ['name' => $label, 'mime' => $type . '/' . $subtype, 'size' => (int)($part[6] ?? 0),
                'section' => $section, 'encoding' => \core_text::strtolower((string)($part[5] ?? ''))];
            return;
        }
        if ($type !== 'text' || !in_array($subtype, ['plain', 'html'], true) || $parts[$subtype === 'plain' ? 'text' : 'html']) {
            return;
        }
        $parts[$subtype === 'plain' ? 'text' : 'html'] = clean_param($this->part($uid, $section, $part, $params), PARAM_RAW);
    }

    /**
     * The bytes of an attachment of a mail, as message() found it; with PEEK, so that nothing is marked as read.
     *
     * @param int $uid
     * @param array $attachment With its section and encoding.
     * @return string|null
     */
    public function attachment(int $uid, array $attachment): ?string {
        $section = (string)($attachment['section'] ?? '');
        if (!preg_match('/^[0-9]+(\.[0-9]+)*$/', $section)) {
            return null;
        }
        $fetched = $this->client->fetch($this->folder, $uid, true, ['BODY.PEEK[' . $section . ']']);
        $one = is_array($fetched) ? reset($fetched) : null;
        $body = $one ? ($one->bodypart[$section] ?? null) : null;
        if (!is_string($body)) {
            return null;
        }
        $encoding = (string)($attachment['encoding'] ?? '');
        if ($encoding === 'base64') {
            return (string)base64_decode($body);
        }
        return $encoding === 'quoted-printable' ? quoted_printable_decode($body) : $body;
    }

    /**
     * One part of a mail, decoded.
     *
     * @param int $uid
     * @param string $section
     * @param array $part Its structure.
     * @param array $params Its parameters.
     * @return string
     */
    private function part(int $uid, string $section, array $part, array $params): string {
        // With PEEK, so that it is not marked as read; decoded here, as Moodle does with its incoming mail.
        $fetched = $this->client->fetch($this->folder, $uid, true, ['BODY.PEEK[' . $section . ']']);
        $one = is_array($fetched) ? reset($fetched) : null;
        $body = $one ? ($one->bodypart[$section] ?? null) : null;
        if (!is_string($body)) {
            return '';
        }
        $encoding = str_ends_with($section, '.HEADER') ? '' : \core_text::strtolower((string)($part[5] ?? ''));
        if ($encoding === 'quoted-printable') {
            $body = quoted_printable_decode($body);
        } else if ($encoding === 'base64') {
            $body = (string)base64_decode($body);
        }
        return \core_text::convert($body, $params['charset'] ?? 'utf-8');
    }

    /**
     * Who writes, from a From header: the name decoded and the address in small letters.
     *
     * @param string $raw
     * @return string[] [name, address]
     */
    private static function address(string $raw): array {
        $raw = trim($raw);
        if (preg_match('/^(.*)<([^<>]+)>\s*$/s', $raw, $match)) {
            $name = trim(self::words(trim($match[1])), " \t\"'");
            $email = trim($match[2]);
        } else {
            $name = '';
            $email = trim($raw, " \t<>");
        }
        return [$name, \core_text::strtolower($email)];
    }

    /**
     * The encoded words of a header (RFC 2047), in UTF-8.
     *
     * @param string $text
     * @return string
     */
    private static function words(string $text): string {
        if (strpos($text, '=?') === false) {
            return $text;
        }
        $decoded = @iconv_mime_decode($text, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
        return $decoded === false ? $text : $decoded;
    }

    /**
     * The parameters of a part, by name in small letters.
     *
     * @param mixed $list Name and value, one after the other.
     * @return array
     */
    private static function params($list): array {
        $out = [];
        $list = is_array($list) ? array_values($list) : [];
        for ($i = 0; $i + 1 < count($list); $i += 2) {
            $out[\core_text::strtolower((string)$list[$i])] = (string)$list[$i + 1];
        }
        return $out;
    }
}
