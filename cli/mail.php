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
 * The way of the mails of the tools, from the command line: the same as the page «Mail».
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_oksigeniamarandu\local\mail\check;
use local_oksigeniamarandu\local\mail\events;
use local_oksigeniamarandu\local\mail\inbox;
use local_oksigeniamarandu\local\mail\mailer;
use local_oksigeniamarandu\local\mail\page;
use local_oksigeniamarandu\local\mail\quota;
use local_oksigeniamarandu\local\mail\settings;

[$options, $unrecognised] = cli_get_params([
    'help' => false,
    'keys-file' => '',
    'from' => null,
    'from-name' => null,
    'replyto' => null,
    'home' => null,
    'quota' => null,
    'routine' => null,
    'sandbox' => null,
    'check' => false,
    'way' => null,
    'test' => '',
    'events' => false,
    'release' => false,
    'forget' => '',
    'status' => false,
    'ms-way' => null,
    'ms-domains' => null,
    'ms-warm' => null,
    'site-cap' => null,
    'way-for' => '',
    'send-test' => '',
    'site-from' => null,
    'test-file' => '',
    'test-subject' => '',
    'test-reason' => '',
    'sender' => null,
    'sender-name' => '',
    'tool' => '',
    'inbox' => '',
    'inbox-host' => '',
    'inbox-user' => '',
    'inbox-password-file' => '',
    'inbox-since' => '',
    'inbox-off' => false,
    'inbox-folders' => '',
    'inbox-site-password' => false,
    'inbox-read' => false,
    'relay-host' => null,
    'relay-secure' => null,
    'relay-user' => null,
    'relay-password-file' => '',
    'relay-rate' => null,
    'relay-cap' => null,
    'relay-bounce' => null,
    'copy-to' => null,
    'org-address' => null,
    'privacy-url' => null,
    'log' => '',
], ['h' => 'help']);

if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognised)));
}

$c = 'local_oksigeniamarandu';
$nothing = $options['keys-file'] === '' && $options['from'] === null && $options['from-name'] === null
    && $options['replyto'] === null && $options['home'] === null && $options['quota'] === null
    && $options['routine'] === null && $options['sandbox'] === null && !$options['check'] && $options['way'] === null
    && $options['test'] === '' && !$options['events'] && !$options['release'] && $options['forget'] === ''
    && $options['ms-way'] === null && $options['ms-domains'] === null && $options['ms-warm'] === null
    && $options['site-cap'] === null && $options['way-for'] === '' && $options['send-test'] === ''
    && $options['site-from'] === null && $options['sender'] === null && $options['inbox'] === ''
    && !$options['inbox-read'] && $options['relay-host'] === null && $options['relay-secure'] === null
    && $options['relay-user'] === null && $options['relay-password-file'] === '' && $options['relay-rate'] === null
    && $options['relay-cap'] === null && $options['relay-bounce'] === null && $options['copy-to'] === null
    && $options['org-address'] === null && $options['privacy-url'] === null
    && $options['log'] === '';
if ($options['help'] || ($nothing && !$options['status'])) {
    echo "The way of the mails of the tools: every mail by the SMTP relay of the organization (its own mail service);
or the addresses of home by the mail of the site, and the rest by the mail of the site or by Mailjet, from the
authenticated domain of the organization.

Options:
--keys-file=PATH     The key and the secret of Mailjet, one per line, in PATH; - reads them from the standard input.
                     They are kept encrypted and never shown.
--from=EMAIL         The address the mails out of home go from by Mailjet (an active sender of the account, on a
                     domain with DKIM).
--from-name=TEXT     Its name; empty for the name of the site.
--replyto=EMAIL      The address of the organization the answers go to; empty for none.
--home=DOMAINS       The domains of home, comma separated; empty for that of the no-reply address of the site.
--quota=N            The mails a month of the plan of Mailjet; 0 for none.
--routine=PCT        The share of the quota from which what is routine goes by the mail of the site (80 by default).
--sandbox=0|1        Mailjet only checks the mails and does not send them (1), for a site of tests.
--check              Asks Mailjet whether the keys, the sender and the domain are ready.
--way=site|mailjet|relay The way of the mails: relay, every mail by the relay of the organization (once --relay-host and
                     --from are set); mailjet, out of home by Mailjet (once --check says it is ready); site, by the
                     mail of the site.
--relay-host=HOST:PORT The SMTP relay of the organization, such as smtp-relay.gmail.com:587 (587 by default).
--relay-secure=tls|ssl|none How it is secured: tls (STARTTLS, by default), ssl or none.
--relay-user=USER    Its user, for a relay that asks for one; empty for one that takes the server by its address.
--relay-password-file=PATH Its password in PATH; - reads it from the standard input; an empty file takes it away.
                     Kept encrypted and never shown.
--relay-rate=N       The mails a minute of what waits in the line, by the relay (30 by default).
--relay-cap=N        The most mails a day of what waits in the line, by the relay (9000 by default; 0 for none).
--relay-bounce=EMAIL The address that receives what comes back of the mails from the address of the organization (that
                     of a tool with its own address is always its own); empty for the --from address. Read its
                     mailbox with --inbox=local_oksigeniamarandu, so that what comes back is noted.
--org-address=TEXT   The postal address of the organization, at the foot of every mail in the common look (\n for a new
                     line); empty for none.
--privacy-url=URL    Its page about the protection of the data (https), a link at the foot; empty for none.
--copy-to=EMAIL      Who receives a copy apart of every mail that goes from the address of the organization (not
                     from that of a tool, nor a test), by the same way: «Copy to <address>: <subject>», its links
                     without their address and without the way to leave. Empty for nobody. It is not a recipient:
                     neither the list of mails sent nor what comes back count it.
--log=PATH           Notes in «Mail sent» the mails a program sent by itself, one JSON object a line in PATH (- for the
                     standard input): tool (a component, or a name such as felicitaciones), email, subject, html,
                     text, time (a timestamp or a date), status (sent or failed), error, ref, from, fromname, replyto,
                     bcc, messageid and files (each with name, mime and base64; with cid, a picture inside the HTML).
                     A line with id or messageid, and status bounced, returned, refused or failed, and reason, says
                     what became of one noted before. It prints the id of each.
--test=EMAIL         Sends a test by Mailjet, whatever the way is, and says how it went.
--events             Makes Mailjet tell its bounces, blocks and spam to this site.
--release            Lets go by Mailjet what waits for the quota of the month.
--forget=EMAIL       An address that came back, was blocked or marked spam receives again.
--ms-way=site|mailjet The way of the mails to Microsoft (Hotmail, Outlook, Live…): site, by the mail of the site, while
                     the domain of Mailjet makes its name there; mailjet, as the rest (by default).
--ms-domains=LIST    The domains of Microsoft, comma separated; «hotmail.*» is any ending. Empty for the default ones.
--ms-warm=N          With --ms-way=site, the first N mails of the day to Microsoft still by Mailjet (10; 0 for none).
--site-cap=N         With --ms-way=site, the most mails a day to Microsoft by the mail of the site (1500); then Mailjet.
--way-for=EMAIL      Says the way a mail to EMAIL would go now, without sending it nor counting it.
--send-test=EMAIL    Sends a test by the way a mail to EMAIL goes now, and says which.
--test-file=PATH     With --test or --send-test, a letter of your own instead of the short test (- for the standard
                     input): paragraphs between blank lines; an address of the site alone becomes a button.
--test-subject=TEXT  Its subject (needed with --test-file).
--test-reason=TEXT   The line at its foot that says why it arrives; empty for none.
--site-from=EMAIL    The address the mails by the mail of the site go from, one that exists and answers (the answers
                     go to it too); empty for the no-reply address of the site. With an SMTP that signs in, an
                     address that account may send as.
--sender=TOOL=EMAIL  A tool writes from an address of its own (an active sender of Mailjet, or on an active domain, with
                     DKIM), and its answers go there: its mails go apart, always by Mailjet, home and Microsoft too.
                     TOOL= alone takes it away: the tool writes from the address of the organization again.
--sender-name=TEXT   With --sender, its name; empty for that of the organization.
--tool=COMPONENT     With --way-for, --send-test or --test, as if that tool sent it.
--inbox=TOOL         Reads the mailbox of a tool by IMAP every five minutes, only reading (nothing is marked as read),
                     and tells its tool each answer; what came back is noted as a bounce. With the relay,
                     local_oksigeniamarandu is the mailbox of --relay-bounce, which may be shared with other
                     programs: there only what comes back of the mails of Marandu is taken (by its Message-ID), and
                     nothing is kept as an answer. With:
  --inbox-host=HOST:PORT     Its server, such as imap.example.org:993 (993 is SSL; any other port, STARTTLS).
  --inbox-user=USER          Its user, most often the address.
  --inbox-password-file=PATH Its password (of an application, if the account asks for a second step) in PATH; - reads it
                             from the standard input. Kept encrypted and never shown.
  --inbox-since=YYYY-MM-DD   The first time, it reads from that day on (today if not given).
  --inbox-folders=LIST       The folders it reads, comma separated, such as INBOX,[Gmail]/Papelera,[Gmail]/Spam (only
                             INBOX if not given). Each is opened only to read (EXAMINE). Alone with --inbox, it changes
                             only the folders of a mailbox already read, with its password: each goes on where it
                             stopped. A folder of all the mail ([Gmail]/Todos in Spanish) and the bin keep what a person
                             archives or deletes before it is read; what the mailbox sent itself is not fetched.
  --inbox-site-password      It enters with the password of the mail of the site (the same account as its SMTP), read
                             each time and never kept here; without --inbox-user, with its user too.
  --inbox-off                Stops reading it; what was read stays.
--inbox-read         Reads every mailbox now, and says how many answers it kept.
--status             Shows how it is.
-h, --help           This help.

Example:
  printf '%s\\n%s\\n' \"\$KEY\" \"\$SECRET\" | php cli/mail.php --keys-file=- --from=avisos@example.org --quota=15000 --check
";
    exit(0);
}

if ($options['keys-file'] !== '') {
    $text = $options['keys-file'] === '-' ? stream_get_contents(STDIN) : @file_get_contents($options['keys-file']);
    $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$text)), 'strlen'));
    if (count($lines) < 2) {
        cli_error('The key and the secret, one per line.');
    }
    settings::set_keys($lines[0], $lines[1]);
    echo "Keys: kept\n";
}
foreach (['from' => 'mjfrom', 'replyto' => 'mjreplyto'] as $option => $setting) {
    if ($options[$option] !== null) {
        $value = trim((string)$options[$option]);
        if ($value !== '' && !validate_email($value)) {
            cli_error('Not an address: ' . $value);
        }
        set_config($setting, $value, $c);
    }
}
if ($options['from-name'] !== null) {
    set_config('mjfromname', clean_param((string)$options['from-name'], PARAM_TEXT), $c);
}
if ($options['home'] !== null) {
    set_config('mailhome', implode(', ', settings::domains((string)$options['home'])), $c);
}
if ($options['quota'] !== null) {
    set_config('mailquota', max(0, (int)$options['quota']), $c);
}
if ($options['routine'] !== null) {
    set_config('mailroutine', max(0, min(100, (int)$options['routine'])), $c);
}
if ($options['sandbox'] !== null) {
    set_config('mailsandbox', (int)!empty($options['sandbox']), $c);
}
if ($options['check'] || $options['keys-file'] !== '' || $options['from'] !== null) {
    if (settings::keys()) {
        $state = check::run();
        echo 'Mailjet: ' . implode(', ', array_map(fn($part) => $part . ' ' . $state[$part], check::PARTS))
            . ($state['error'] !== '' ? ' (' . $state['error'] . ')' : '') . "\n";
    }
}
if (
    $options['relay-host'] !== null || $options['relay-secure'] !== null || $options['relay-user'] !== null
    || $options['relay-password-file'] !== '' || $options['relay-rate'] !== null || $options['relay-cap'] !== null
) {
    $relay = settings::relay();
    $host = $options['relay-host'] !== null ? trim((string)$options['relay-host'])
        : ($relay['host'] !== '' ? $relay['host'] . ':' . $relay['port'] : '');
    if ($host !== '' && !preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host)) {
        cli_error('--relay-host is HOST or HOST:PORT, such as smtp-relay.gmail.com:587.');
    }
    $secure = $options['relay-secure'] !== null ? (string)$options['relay-secure'] : ($relay['secure'] ?: 'none');
    if (!in_array($secure, ['tls', 'ssl', 'none'], true)) {
        cli_error('--relay-secure is tls, ssl or none.');
    }
    $password = null;
    if ($options['relay-password-file'] !== '') {
        $file = (string)$options['relay-password-file'];
        $read = $file === '-' ? stream_get_contents(STDIN) : @file_get_contents($file);
        if ($read === false) {
            cli_error('The password file cannot be read.');
        }
        $password = trim((string)$read);
    }
    settings::set_relay(
        $host,
        $secure,
        $options['relay-user'] !== null ? (string)$options['relay-user'] : null,
        $password,
        $options['relay-rate'] !== null ? (int)$options['relay-rate'] : null,
        $options['relay-cap'] !== null ? (int)$options['relay-cap'] : null
    );
    echo 'Relay: kept' . "\n";
}
if ($options['relay-bounce'] !== null) {
    $bounce = \core_text::strtolower(trim((string)$options['relay-bounce']));
    if ($bounce !== '' && !validate_email($bounce)) {
        cli_error('--relay-bounce is an address, or empty.');
    }
    set_config('relaybounce', $bounce, $c);
    echo 'What comes back, to: ' . settings::relay_bounce('') . "\n";
}
if ($options['org-address'] !== null || $options['privacy-url'] !== null) {
    $address = $options['org-address'] === null ? null : str_replace('\n', "\n", (string)$options['org-address']);
    if (!settings::set_foot($address, $options['privacy-url'] === null ? null : (string)$options['privacy-url'])) {
        cli_error('--privacy-url is an https address, or empty.');
    }
    echo 'Foot: ' . (implode(', ', settings::address()) ?: 'no address') . '; ' . (settings::privacy_url() ?: 'no page of privacy')
        . "\n";
}
if ($options['copy-to'] !== null) {
    if (!settings::set_copy_to((string)$options['copy-to'])) {
        cli_error('--copy-to is an address, or empty.');
    }
    echo 'A copy apart of what goes from the organization, to: ' . (settings::copy_to() ?: 'nobody') . "\n";
}
if ($options['log'] !== '') {
    $file = (string)$options['log'];
    $handle = $file === '-' ? STDIN : @fopen($file, 'r');
    if (!$handle) {
        cli_error('--log: the file does not open.');
    }
    $line = 0;
    while (($json = fgets($handle)) !== false) {
        $line++;
        if (trim($json) === '') {
            continue;
        }
        $mail = json_decode($json, true);
        if (!is_array($mail)) {
            echo 'Line ' . $line . ": not JSON\n";
            continue;
        }
        $tool = trim((string)($mail['tool'] ?? ''));
        $which = $mail['id'] ?? ($mail['messageid'] ?? null);
        $status = (string)($mail['status'] ?? 'sent');
        if ($which !== null && !in_array($status, ['sent', ''], true) && !isset($mail['email'])) {
            $found = \local_oksigeniamarandu\local\mail\sent::log_status($tool, $which, $status, (string)($mail['reason'] ?? ''));
            echo 'Line ' . $line . ': ' . ($found ? 'noted as ' . $status : 'not found') . "\n";
            continue;
        }
        $time = $mail['time'] ?? 0;
        $time = is_numeric($time) ? (int)$time : (int)strtotime((string)$time);
        $files = [];
        foreach ((array)($mail['files'] ?? []) as $one) {
            $one = (array)$one;
            $data = base64_decode((string)($one['base64'] ?? ''), true);
            if ($data !== false && $data !== '') {
                $files[] = ['name' => (string)($one['name'] ?? ''), 'mime' => (string)($one['mime'] ?? ''), 'data' => $data,
                    'cid' => (string)($one['cid'] ?? '')];
            }
        }
        $id = \local_oksigeniamarandu\local\mail\sent::log(
            $tool,
            (string)($mail['email'] ?? ''),
            (string)($mail['subject'] ?? ''),
            (string)($mail['html'] ?? ''),
            (string)($mail['text'] ?? ''),
            ['time' => $time, 'status' => $status === 'failed' ? 'failed' : 'sent', 'files' => $files]
                + array_intersect_key($mail, array_flip(['error', 'ref', 'from', 'fromname', 'replyto', 'bcc', 'messageid']))
        );
        echo 'Line ' . $line . ': ' . ($id ? 'id ' . $id : 'not noted (tool and address)') . "\n";
    }
    if ($file !== '-') {
        fclose($handle);
    }
}
if ($options['way'] !== null) {
    if (!in_array($options['way'], ['site', 'mailjet', 'relay'], true)) {
        cli_error('--way is site, mailjet or relay.');
    }
    if ($options['way'] === 'mailjet' && !check::ready()) {
        cli_error('Mailjet is not ready: --check says what is missing.');
    }
    if ($options['way'] === 'relay' && (settings::relay()['host'] === '' || settings::from()[0] === '')) {
        cli_error('The relay is not ready: --relay-host and --from are needed.');
    }
    set_config('mailway', $options['way'], $c);
    echo 'Way out of home: ' . $options['way'] . "\n";
}
if ($options['ms-way'] !== null) {
    if (!in_array($options['ms-way'], ['site', 'mailjet'], true)) {
        cli_error('--ms-way is site or mailjet.');
    }
    set_config('mailmsway', $options['ms-way'], $c);
}
if ($options['ms-domains'] !== null) {
    set_config('mailmsdomains', trim((string)$options['ms-domains']), $c);
}
if ($options['ms-warm'] !== null) {
    set_config('mailmswarm', max(0, (int)$options['ms-warm']), $c);
}
if ($options['site-cap'] !== null) {
    set_config('mailsitecap', max(0, (int)$options['site-cap']), $c);
}
if ($options['site-from'] !== null) {
    $value = trim((string)$options['site-from']);
    if ($value !== '' && !validate_email($value)) {
        cli_error('Not an address: ' . $value);
    }
    set_config('mailsitefrom', $value, $c);
}
if ($options['sender'] !== null) {
    $parts = explode('=', (string)$options['sender'], 2);
    $tool = clean_param(trim($parts[0]), PARAM_COMPONENT);
    $email = \core_text::strtolower(trim($parts[1] ?? ''));
    if ($tool === '' || $tool === $c || count($parts) < 2) {
        cli_error('--sender is TOOL=EMAIL, such as local_oksigeniameals=kitchen@example.org; TOOL= takes it away.');
    }
    if ($email === '') {
        settings::set_sender($tool, '');
        echo 'Sender of ' . $tool . ": that of the organization\n";
    } else {
        if (!validate_email($email)) {
            cli_error('Not an address: ' . $email);
        }
        $ready = check::sender_ready($email);
        if ($ready !== 'ok') {
            cli_error('Mailjet cannot send from ' . $email . ': ' . $ready);
        }
        settings::set_sender($tool, $email, (string)$options['sender-name']);
        echo 'Sender of ' . $tool . ': ' . implode(' ', settings::sender($tool)) . "\n";
    }
}
if ($options['inbox'] !== '') {
    $box = clean_param(trim((string)$options['inbox']), PARAM_COMPONENT);
    if ($box === '') {
        cli_error('--inbox is a tool, such as local_oksigeniameals; ' . $c . ' reads the mailbox of --relay-bounce.');
    }
    if ($options['inbox-off']) {
        inbox::remove($box);
        echo 'Mailbox of ' . $box . ": not read any more\n";
    } else {
        $file = (string)$options['inbox-password-file'];
        $password = $file === '-' ? stream_get_contents(STDIN) : ($file !== '' ? @file_get_contents($file) : '');
        $sitepass = !empty($options['inbox-site-password']);
        $user = (string)$options['inbox-user'];
        if ($sitepass && trim($user) === '') {
            $user = (string)($CFG->smtpuser ?? '');
        }
        $folders = $options['inbox-folders'] !== '' ? explode(',', (string)$options['inbox-folders']) : [];
        $onlyfolders = $folders && trim((string)$options['inbox-host']) === '' && trim($user) === '' && $file === ''
            && !$sitepass && $options['inbox-since'] === '';
        $since = time();
        if ($options['inbox-since'] !== '') {
            $zone = \core_date::get_server_timezone_object();
            $date = \DateTime::createFromFormat('!Y-m-d', trim((string)$options['inbox-since']), $zone);
            if (!$date) {
                cli_error('--inbox-since is a day, such as 2026-12-04.');
            }
            $since = $date->getTimestamp();
        }
        // The mailbox of Marandu itself is that of what comes back of the mails of the organization.
        $error = $onlyfolders ? inbox::set_folders($box, $folders) : inbox::set(
            $box,
            (string)$options['inbox-host'],
            $user,
            (string)$password,
            $since,
            null,
            $folders,
            $sitepass,
            $box === $c
        );
        if ($error !== '' && $onlyfolders) {
            cli_error('The folders of the mailbox of ' . $box . ' did not open: ' . $error . '. They stay as they were.');
        }
        if ($error !== '') {
            cli_error('The mailbox of ' . $box . ' did not open: ' . $error . '. Nothing was kept.');
        }
        $state = inbox::all()[$box];
        echo 'Mailbox of ' . $box . ': ' . $state['user'] . ' at ' . $state['host'] . ' (' . implode(', ', $state['folders'])
            . ($state['sitepass'] ? ', with the password of the mail of the site' : '')
            . ($state['returns'] ? ', only what comes back of the mails of Marandu' : '') . '), read from '
            . userdate($state['since'], '%d-%m-%Y') . '; answers kept: ' . $state['count'] . "\n";
    }
}
if ($options['inbox-read']) {
    foreach (inbox::read() as $component => $result) {
        echo 'Mailbox of ' . $component . ': ' . (is_int($result) ? $result . ' new answers' : 'not read (' . $result . ')') . "\n";
    }
}
$tool = $options['tool'] !== '' ? clean_param((string)$options['tool'], PARAM_COMPONENT) : '';
$own = null;
if ($options['test-file'] !== '') {
    $text = $options['test-file'] === '-' ? stream_get_contents(STDIN) : @file_get_contents($options['test-file']);
    if (trim((string)$text) === '' || trim((string)$options['test-subject']) === '') {
        cli_error('--test-file needs a text and --test-subject a subject.');
    }
    $own = ['subject' => trim((string)$options['test-subject']), 'text' => (string)$text,
        'reason' => trim((string)$options['test-reason'])];
}
if ($options['way-for'] !== '') {
    $email = trim((string)$options['way-for']);
    $way = mailer::route(
        ['email' => \core_text::strtolower($email), 'bulk' => false, 'later' => false, 'routine' => false, 'component' => $tool],
        time(),
        quota::used(time()),
        $why,
        false
    );
    echo 'Way for ' . $email . ': ' . ($way === 'site' ? 'the mail of the site' : $way) . ($why ? ' (' . $why . ')' : '')
        . ($way === 'relay' ? ', from ' . (settings::sender($tool) ?: settings::from())[0] . ', what comes back to '
            . settings::relay_bounce($tool) : '') . "\n";
}
if ($options['send-test'] !== '') {
    $result = check::test(trim((string)$options['send-test']), null, true, $own, $tool);
    $ways = ['site' => 'the mail of the site', 'mailjet' => 'Mailjet', 'relay' => 'the relay'];
    echo 'Test: ' . ($result['ok'] ? 'sent by ' . ($ways[$result['way']] ?? $result['way'])
        : 'not sent (' . $result['error'] . ')') . "\n";
}
if ($options['test'] !== '') {
    $result = check::test(trim((string)$options['test']), null, false, $own, $tool);
    echo 'Test: ' . ($result['ok'] ? 'sent by ' . ($result['way'] === 'relay' ? 'the relay' : 'Mailjet')
        : 'not sent (' . $result['error'] . ')') . "\n";
}
if ($options['events']) {
    echo 'Events of Mailjet to this site: ' . (page::listen() ? 'yes' : 'Mailjet did not take them') . "\n";
}
if ($options['release']) {
    echo 'Let go: ' . mailer::release() . "\n";
}
if ($options['forget'] !== '') {
    echo 'Receives again: ' . (events::forget((string)$options['forget']) ? 'yes' : 'it was not noted') . "\n";
}
if ($options['status'] || !$nothing) {
    $now = time();
    $state = quota::state($now);
    [$from, $name] = settings::from();
    $checked = check::last();
    $relay = settings::relay();
    echo 'Foot of the mails: ' . (implode(', ', settings::address()) ?: 'no address') . '; '
        . (settings::privacy_url() ?: 'no page of privacy') . "\n";
    if (settings::relay_chosen()) {
        echo 'Every mail: by the relay ' . $relay['host'] . ':' . $relay['port'] . ' (' . ($relay['secure'] ?: 'none')
            . ($relay['user'] !== '' ? ', user ' . $relay['user'] : ', by the address of the server') . '), '
            . $relay['rate'] . ' a minute and up to ' . ($relay['cap'] ?: 'no cap') . ' a day of what waits; today '
            . $DB->count_records_select(mailer::TABLE, "way = 'relay' AND timesent >= :day", ['day' => usergetmidnight($now)])
            . ', what comes back to ' . settings::relay_bounce('') . " (a tool with its own address, to it)"
            . (settings::copy_to() !== '' ? '; a copy apart of what goes from the organization to ' . settings::copy_to() : '')
            . "\n";
    } else {
        echo 'Home: ' . implode(', ', settings::home_domains()) . ", by the mail of the site\n";
        echo 'Out of home: ' . (settings::mailjet_chosen() ? 'Mailjet' : 'the mail of the site')
            . (mailer::paused($now) ? ' (Mailjet aside: ' . mailer::paused($now)['error'] . ')' : '') . "\n";
        if ($relay['host'] !== '') {
            echo 'Relay: ' . $relay['host'] . ':' . $relay['port'] . ", kept but not chosen\n";
        }
    }
    echo 'Mailjet: keys ' . (settings::keys() ? 'set' : 'none') . ', from ' . ($from ?: '-') . ' (' . $name . '), reply to '
        . (settings::replyto() ?: '-') . (get_config($c, 'mailsandbox') ? ', sandbox' : '') . "\n";
    if ($checked) {
        echo 'Checked: ' . implode(', ', array_map(fn($part) => $part . ' ' . $checked[$part], check::PARTS)) . ' at '
            . userdate((int)$checked['time']) . "\n";
    }
    echo 'By the mail of the site, from: ' . (settings::site_from() ?: 'the no-reply address of the site') . "\n";
    foreach (settings::senders() as $component => [$email, $sendername]) {
        echo 'Sender of ' . $component . ': ' . $email . ' (' . $sendername . '), always by '
            . (settings::relay_chosen() ? 'the relay' : 'Mailjet') . "\n";
    }
    foreach (inbox::all() as $component => $box) {
        echo 'Mailbox of ' . $component . ': ' . $box['user'] . ' at ' . $box['host'] . ' (' . implode(', ', $box['folders'])
            . ($box['sitepass'] ? ', with the password of the mail of the site' : '')
            . ($box['returns'] ? ', only what comes back of the mails of Marandu' : '') . '), from '
            . userdate($box['since'], '%d-%m-%Y') . ', ' . $box['count'] . ' answers, last read '
            . ($box['read'] ? userdate($box['read']) : 'never') . ($box['error'] !== '' ? ' (' . $box['error'] . ')' : '')
            . "\n";
    }
    if (!settings::relay_chosen()) {
        echo 'Microsoft: ' . (settings::microsoft_way() === 'site' ? 'by the mail of the site, ' . settings::warm()
            . ' a day by Mailjet first, up to ' . settings::site_cap() . ' a day' : 'by Mailjet, as the rest') . ' ('
            . implode(', ', settings::microsoft_domains()) . ")\n";
    }
    echo 'Month: ' . $state['used'] . ($state['quota'] ? ' of ' . $state['quota'] . ' (routine by the site from '
        . $state['routine'] . ')' : '') . ($state['counted'] ? ', Mailjet counted ' . $state['counted']['sent'] : '')
        . ', waiting for the quota ' . $state['waiting'] . "\n";
    echo 'In the line now: ' . $DB->count_records(mailer::TABLE, ['status' => 'queued']) . "\n";
}
