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
 * How the mails of the plugins go out: all by the SMTP relay of the organization, with its server and its pace; or the
 * domains of home, which go by the mail of the site, and the way of the rest, the mail of the site too or Mailjet from the
 * authenticated domain of the organization, with its keys, its sender, the address to answer to and the quota of the
 * month.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings {
    /** The plugin. */
    private const C = 'local_oksigeniamarandu';

    /** The share of the quota from which what is routine goes by the mail of the site, until the site says another. */
    public const ROUTINE = 80;

    /** The domains of Microsoft, unless the site says others: a «.*» is any ending (hotmail.es, hotmail.co.uk). */
    public const MICROSOFT = 'hotmail.*, outlook.*, live.*, msn.com, windowslive.com';

    /** How many mails a day to Microsoft still go by Mailjet when they go by the mail of the site: its warming up. */
    public const WARM = 10;

    /** The most mails a day to Microsoft by the mail of the site; past it, by Mailjet. */
    public const SITECAP = 1500;

    /** The mails a minute of what waits, by the relay, until the site says another: a pace no server takes for a flood. */
    public const RELAYRATE = 30;

    /** The most mails a day of what waits, by the relay (Google takes some 10,000 recipients a day, with room left). */
    public const RELAYCAP = 9000;

    /**
     * The domains of home: what is written on the page, or the domain of the no-reply address of the site.
     *
     * @return string[]
     */
    public static function home_domains(): array {
        global $CFG;
        $list = self::domains((string)get_config(self::C, 'mailhome'));
        if (!$list && !empty($CFG->noreplyaddress) && strpos((string)$CFG->noreplyaddress, '@') !== false) {
            $list = self::domains(substr((string)$CFG->noreplyaddress, strrpos((string)$CFG->noreplyaddress, '@') + 1));
        }
        return $list;
    }

    /**
     * A list of domains, written with commas, spaces or lines, clean and without repeats.
     *
     * @param string $text
     * @return string[]
     */
    public static function domains(string $text): array {
        $out = [];
        foreach (preg_split('/[\s,;]+/', \core_text::strtolower($text)) as $one) {
            $one = trim(ltrim($one, '@'), '. ');
            if ($one !== '' && preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $one)) {
                $out[$one] = $one;
            }
        }
        return array_values($out);
    }

    /**
     * Whether an address is of home: its domain is one of home, or under one of them.
     *
     * @param string $email
     * @return bool
     */
    public static function is_home(string $email): bool {
        $at = strrpos($email, '@');
        if ($at === false) {
            return false;
        }
        $domain = \core_text::strtolower(substr($email, $at + 1));
        foreach (self::home_domains() as $home) {
            if ($domain === $home || substr($domain, -strlen($home) - 1) === '.' . $home) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the mails to addresses out of home go by Mailjet: chosen, with its keys and its sender.
     *
     * @return bool
     */
    public static function mailjet_chosen(): bool {
        return get_config(self::C, 'mailway') === 'mailjet' && self::keys() !== null && self::from()[0] !== '';
    }

    /**
     * Whether every mail of the tools goes by the SMTP relay of the organization (its own mail service, such as the relay
     * of Google Workspace or of Microsoft 365): chosen, with its server and the sender of the organization. Then Mailjet is
     * not used at all, and there is no lane for Microsoft: the relay is the mail of the organization itself.
     *
     * @return bool
     */
    public static function relay_chosen(): bool {
        return get_config(self::C, 'mailway') === 'relay' && self::relay()['host'] !== '' && self::from()[0] !== '';
    }

    /**
     * The SMTP relay of the organization, without its password.
     *
     * @return array host, port, secure (tls, ssl or empty), user, rate (mails a minute of what waits) and cap (mails a
     *     day of what waits).
     */
    public static function relay(): array {
        $server = trim((string)get_config(self::C, 'relayhost'));
        $port = 587;
        if (preg_match('/^(.+):(\d+)$/', $server, $match)) {
            $server = $match[1];
            $port = (int)$match[2];
        }
        $secure = (string)get_config(self::C, 'relaysecure');
        $rate = get_config(self::C, 'relayrate');
        $cap = get_config(self::C, 'relaycap');
        return [
            'host' => preg_match('/^[a-z0-9.-]+$/i', $server) ? \core_text::strtolower($server) : '',
            'port' => $port,
            'secure' => in_array($secure, ['tls', 'ssl', 'none'], true) ? ($secure === 'none' ? '' : $secure) : 'tls',
            'user' => trim((string)get_config(self::C, 'relayuser')),
            'rate' => $rate === false || $rate === '' ? self::RELAYRATE : max(1, (int)$rate),
            'cap' => $cap === false || $cap === '' ? self::RELAYCAP : max(0, (int)$cap),
        ];
    }

    /**
     * The password of the relay, when it asks for one; empty when it takes the server by its address, as the relay of
     * Google does.
     *
     * @return string
     */
    public static function relay_password(): string {
        $kept = (string)get_config(self::C, 'relaypass');
        if ($kept === '') {
            return '';
        }
        try {
            return \core\encryption::decrypt($kept);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Keeps the relay of the organization: its server (with its port after a colon), how it is secured, its user and
     * password (empty, for a relay that takes the server by its address), and its pace.
     *
     * @param string $host
     * @param string $secure tls, ssl or none.
     * @param string|null $user Null leaves it as it is.
     * @param string|null $password Null leaves it as it is.
     * @param int|null $rate
     * @param int|null $cap
     */
    public static function set_relay(
        string $host,
        string $secure = 'tls',
        ?string $user = null,
        ?string $password = null,
        ?int $rate = null,
        ?int $cap = null
    ): void {
        set_config('relayhost', \core_text::strtolower(trim($host)), self::C);
        set_config('relaysecure', in_array($secure, ['tls', 'ssl', 'none'], true) ? $secure : 'tls', self::C);
        if ($user !== null) {
            set_config('relayuser', trim($user), self::C);
        }
        if ($password !== null) {
            set_config('relaypass', $password === '' ? '' : \core\encryption::encrypt($password), self::C);
        }
        if ($rate !== null) {
            set_config('relayrate', max(1, $rate), self::C);
        }
        if ($cap !== null) {
            set_config('relaycap', max(0, $cap), self::C);
        }
    }

    /**
     * The address that receives what comes back of a mail by the relay (its envelope sender): that of the tool, when it
     * writes from its own, which Marandu reads; if not, the one the site gives, or the sender of the organization.
     *
     * @param string $component
     * @return string
     */
    public static function relay_bounce(string $component): string {
        $own = self::sender($component);
        if ($own) {
            return $own[0];
        }
        $email = trim((string)get_config(self::C, 'relaybounce'));
        return validate_email($email) ? \core_text::strtolower($email) : self::from()[0];
    }

    /**
     * The postal address of the organization, for the foot of its mails: one line, or several.
     *
     * @return string[] Its lines; none if it gave none.
     */
    public static function address(): array {
        $lines = preg_split('/\R/u', trim((string)get_config(self::C, 'mailaddress')));
        return array_values(array_filter(array_map('trim', $lines), 'strlen'));
    }

    /**
     * The page of the organization about the protection of the data, for the foot of its mails.
     *
     * @return string An https address; empty if it gave none.
     */
    public static function privacy_url(): string {
        $url = trim((string)get_config(self::C, 'mailprivacy'));
        return preg_match('~^https://[^\s<>"]+$~i', $url) ? $url : '';
    }

    /**
     * Sets the address and the page of the protection of the data of the foot (address(), privacy_url()); null leaves one
     * as it is, empty takes it away.
     *
     * @param string|null $address Its lines, apart by new lines.
     * @param string|null $privacy An https address.
     * @return bool Whether the page was an https address, or none.
     */
    public static function set_foot(?string $address, ?string $privacy): bool {
        if ($privacy !== null && trim($privacy) !== '' && !preg_match('~^https://[^\s<>"]+$~i', trim($privacy))) {
            return false;
        }
        if ($address !== null) {
            set_config('mailaddress', trim($address), self::C);
        }
        if ($privacy !== null) {
            set_config('mailprivacy', trim($privacy), self::C);
        }
        return true;
    }

    /**
     * Who receives a copy apart of every mail that goes from the address of the organization (not from that of a tool,
     * nor a test): a copy of those is kept in no mailbox, and a person may want to see them. The copy is a mail of its
     * own, «Copy to <address>: <subject>», without the links of its reader nor the way to leave (mailer::copy_of()).
     *
     * @return string Empty for nobody.
     */
    public static function copy_to(): string {
        $email = \core_text::strtolower(trim((string)get_config(self::C, 'mailcopyto')));
        return validate_email($email) ? $email : '';
    }

    /**
     * Sets who receives the copy apart (copy_to()).
     *
     * @param string $email Empty for nobody.
     * @return bool Whether it was an address, or nobody.
     */
    public static function set_copy_to(string $email): bool {
        $email = \core_text::strtolower(trim($email));
        if ($email !== '' && !validate_email($email)) {
            return false;
        }
        set_config('mailcopyto', $email, self::C);
        return true;
    }

    /**
     * The keys of Mailjet, if the site has them.
     *
     * @return string[]|null [key, secret]
     */
    public static function keys(): ?array {
        $key = (string)get_config(self::C, 'mjkey');
        $secret = (string)get_config(self::C, 'mjsecret');
        if ($key === '' || $secret === '') {
            return null;
        }
        try {
            return [\core\encryption::decrypt($key), \core\encryption::decrypt($secret)];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Keeps the keys of Mailjet, encrypted; empty takes them away.
     *
     * @param string $key
     * @param string $secret
     */
    public static function set_keys(string $key, string $secret): void {
        $key = trim($key);
        $secret = trim($secret);
        set_config('mjkey', $key === '' ? '' : \core\encryption::encrypt($key), self::C);
        set_config('mjsecret', $secret === '' ? '' : \core\encryption::encrypt($secret), self::C);
        set_config('mjkeystime', $key === '' ? 0 : time(), self::C);
        set_config('mjchecked', '', self::C);
    }

    /**
     * The address the mails out of home go from by Mailjet, and its name: the one written, or the name of the site.
     *
     * @return string[] [address, name]
     */
    public static function from(): array {
        $email = trim((string)get_config(self::C, 'mjfrom'));
        $name = trim((string)get_config(self::C, 'mjfromname'));
        if ($name === '') {
            $name = format_string(get_site()->fullname, true, ['context' => \context_system::instance(), 'escape' => false]);
        }
        return [validate_email($email) ? $email : '', str_replace(["\r", "\n", '"'], ' ', $name)];
    }

    /**
     * The address the mails by the mail of the site go from, if the site gives one that exists and answers; empty for
     * the no-reply address of the site. With an SMTP that signs in (Google, Microsoft), it has to be an address that
     * account may send as, or the SMTP puts its own.
     *
     * @return string
     */
    public static function site_from(): string {
        $email = trim((string)get_config(self::C, 'mailsitefrom'));
        return validate_email($email) ? $email : '';
    }

    /**
     * The address of the organization that the answers go to, if the site has one.
     *
     * @return string
     */
    public static function replyto(): string {
        $email = trim((string)get_config(self::C, 'mjreplyto'));
        return validate_email($email) ? $email : '';
    }

    /**
     * The address a tool writes from when the organization gave it one of its own, and its name: its mails, the answers
     * to them and what becomes of them go apart from the rest. Null, for the address of the organization.
     *
     * @param string $component
     * @return string[]|null [address, name]
     */
    public static function sender(string $component): ?array {
        $all = self::senders();
        return $component !== '' && isset($all[$component]) ? $all[$component] : null;
    }

    /**
     * The tools with an address of their own.
     *
     * @return array By component: [address, name] (the name of the organization when it gave none).
     */
    public static function senders(): array {
        $kept = json_decode((string)get_config(self::C, 'mailsenders'), true);
        $out = [];
        foreach (is_array($kept) ? $kept : [] as $component => $one) {
            $email = trim((string)($one['email'] ?? ''));
            if (is_string($component) && validate_email($email)) {
                $name = trim(str_replace(["\r", "\n", '"'], ' ', (string)($one['name'] ?? '')));
                $out[$component] = [$email, $name !== '' ? $name : self::from()[1]];
            }
        }
        return $out;
    }

    /**
     * Gives a tool an address of its own, or takes it away (empty): then it writes from that of the organization again.
     *
     * @param string $component
     * @param string $email
     * @param string $name Empty for the name of the organization.
     */
    public static function set_sender(string $component, string $email, string $name = ''): void {
        $kept = json_decode((string)get_config(self::C, 'mailsenders'), true);
        $kept = is_array($kept) ? $kept : [];
        $email = \core_text::strtolower(trim($email));
        if ($email === '') {
            unset($kept[$component]);
        } else {
            $kept[$component] = ['email' => $email, 'name' => trim(clean_param($name, PARAM_TEXT))];
        }
        ksort($kept);
        set_config('mailsenders', $kept ? json_encode($kept) : '', self::C);
    }

    /**
     * The mails a month the plan of Mailjet has; 0, without a quota.
     *
     * @return int
     */
    public static function quota(): int {
        return max(0, (int)get_config(self::C, 'mailquota'));
    }

    /**
     * The domains of Microsoft as the site writes them: whole domains, or the start of one with «.*».
     *
     * @return string[]
     */
    public static function microsoft_domains(): array {
        $value = get_config(self::C, 'mailmsdomains');
        $text = $value === false || trim((string)$value) === '' ? self::MICROSOFT : (string)$value;
        $out = [];
        foreach (preg_split('/[\s,;]+/', \core_text::strtolower($text)) as $one) {
            $one = trim(ltrim($one, '@'), ' ');
            if (preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?(\.\*)?$/', $one)) {
                $out[$one] = $one;
            }
        }
        return array_values($out);
    }

    /**
     * Whether an address is of Microsoft (Hotmail, Outlook, Live…), whose filters judge the reputation of a new domain.
     *
     * @param string $email
     * @return bool
     */
    public static function is_microsoft(string $email): bool {
        $at = strrpos($email, '@');
        if ($at === false) {
            return false;
        }
        $domain = \core_text::strtolower(substr($email, $at + 1));
        foreach (self::microsoft_domains() as $one) {
            if (
                substr($one, -2) === '.*' ? strpos($domain, substr($one, 0, -1)) === 0
                    : ($domain === $one || substr($domain, -strlen($one) - 1) === '.' . $one)
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the mails to Microsoft go by the mail of the site (site) or by Mailjet like the rest (mailjet).
     *
     * @return string
     */
    public static function microsoft_way(): string {
        return get_config(self::C, 'mailmsway') === 'site' ? 'site' : 'mailjet';
    }

    /**
     * How many mails a day to Microsoft still go by Mailjet, to warm up the domain; 0 for none.
     *
     * @return int
     */
    public static function warm(): int {
        $value = get_config(self::C, 'mailmswarm');
        return $value === false || $value === '' ? self::WARM : max(0, (int)$value);
    }

    /**
     * The most mails a day to Microsoft by the mail of the site.
     *
     * @return int
     */
    public static function site_cap(): int {
        $value = get_config(self::C, 'mailsitecap');
        return $value === false || $value === '' ? self::SITECAP : max(0, (int)$value);
    }

    /**
     * The share of the quota from which what is routine goes by the mail of the site.
     *
     * @return int A percentage.
     */
    public static function routine_share(): int {
        $value = get_config(self::C, 'mailroutine');
        return $value === false || $value === '' ? self::ROUTINE : max(0, min(100, (int)$value));
    }

    /**
     * The key in the address Mailjet tells its events to; made the first time it is asked for.
     *
     * @return string
     */
    public static function hook_key(): string {
        $key = (string)get_config(self::C, 'mailhook');
        if ($key === '') {
            $key = random_string(32);
            set_config('mailhook', $key, self::C);
        }
        return $key;
    }

    /**
     * The address Mailjet tells its events to.
     *
     * @return string
     */
    public static function hook_url(): string {
        return (new \moodle_url('/local/oksigeniamarandu/mailjet.php', ['k' => self::hook_key()]))->out(false);
    }
}
