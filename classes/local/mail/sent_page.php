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
 * What the page «Mail sent» shows: the list, with what is asked of it, and each mail as it went.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sent_page {
    /** The component. */
    private const C = 'local_oksigeniamarandu';

    /** The largest picture drawn inside a mail on the page; a larger one is left as it was. */
    private const DRAWN = 3 * 1048576;

    /**
     * What is asked of the list, from the address of the page.
     *
     * @return array q, tool, state, from, to (days, as times) and page.
     */
    public static function filter(): array {
        $day = function (string $name): int {
            $value = trim(optional_param($name, '', PARAM_TEXT));
            $date = $value === '' ? false
                : \DateTime::createFromFormat('!Y-m-d', $value, \core_date::get_user_timezone_object());
            return $date ? $date->getTimestamp() : 0;
        };
        $state = optional_param('state', '', PARAM_ALPHA);
        return [
            'q' => \core_text::substr(trim(optional_param('q', '', PARAM_TEXT)), 0, 100),
            'tool' => \core_text::substr(trim(optional_param('tool', '', PARAM_TEXT)), 0, 100),
            'state' => in_array($state, sent::STATES, true) ? $state : '',
            'from' => $day('from'),
            'to' => $day('to'),
            'page' => max(0, optional_param('page', 0, PARAM_INT)),
        ];
    }

    /**
     * What is asked, as the address keeps it.
     *
     * @param array $filter
     * @return array
     */
    public static function params(array $filter): array {
        $params = [
            'q' => (string)$filter['q'],
            'tool' => (string)$filter['tool'],
            'state' => (string)$filter['state'],
            'from' => $filter['from'] ? self::day((int)$filter['from']) : '',
            'to' => $filter['to'] ? self::day((int)$filter['to']) : '',
            'page' => $filter['page'] ? (string)(int)$filter['page'] : '',
        ];
        return array_filter($params, fn($value) => $value !== '');
    }

    /**
     * The list as asked: its lines, how many in each state and of each tool, and the way to the older and newer ones.
     *
     * @param array $filter
     * @param int $now
     * @param \moodle_url $base The page.
     * @return array
     */
    public static function list(array $filter, int $now, \moodle_url $base): array {
        $found = sent::search($filter, $now);
        $names = sent::names($found['rows']);
        $url = fn(array $change) => (new \moodle_url($base, self::params($change + $filter)))->out(false);
        $rows = [];
        foreach ($found['rows'] as $row) {
            [$state, $kind, $said] = sent::state($row, $now);
            $rows[] = [
                'url' => (new \moodle_url($base, ['id' => $row->id] + self::params($filter)))->out(false),
                'subject' => trim((string)$row->subject) !== '' ? (string)$row->subject : get_string('sent:nosubject', self::C),
                'name' => $names[(int)$row->id],
                'email' => (string)$row->email,
                'tool' => self::tool_name((string)$row->component),
                'when' => page::when((int)($row->timesent ?: $row->timequeued), $now, true),
                'state' => $state,
                'quiet' => self::quiet($state, $said),
                'statelabel' => get_string('sent:state:' . $state, self::C),
                'why' => self::why($state, $kind, $said),
                'said' => $said !== '' && $state !== 'failed' ? \core_text::substr($said, 0, 140) : '',
            ];
        }
        $states = [['key' => '', 'label' => get_string('sent:chip:all', self::C),
            'count' => page::number(array_sum($found['states'])), 'url' => $url(['state' => '', 'page' => 0]),
            'on' => $filter['state'] === '']];
        foreach (sent::STATES as $state) {
            if ($found['states'][$state] || $filter['state'] === $state) {
                $states[] = ['key' => $state, 'label' => get_string('sent:chip:' . $state, self::C),
                    'count' => page::number($found['states'][$state]), 'url' => $url(['state' => $state, 'page' => 0]),
                    'on' => $filter['state'] === $state];
            }
        }
        $tools = [];
        foreach ($found['tools'] as $tool => $count) {
            $tools[] = ['label' => self::tool_name((string)$tool), 'count' => page::number((int)$count),
                'url' => $url(['tool' => (string)$tool, 'page' => 0]), 'on' => $filter['tool'] === (string)$tool];
        }
        usort($tools, fn($a, $b) => strcoll($a['label'], $b['label']));
        if ($tools) {
            array_unshift($tools, ['label' => get_string('sent:tool:all', self::C), 'count' => '',
                'url' => $url(['tool' => '', 'page' => 0]), 'on' => $filter['tool'] === '']);
        }
        $page = (int)$filter['page'];
        $first = $page * sent::PERPAGE + 1;
        $last = min($found['total'], ($page + 1) * sent::PERPAGE);
        $asked = $filter['q'] !== '' || $filter['tool'] !== '' || $filter['state'] !== '' || $filter['from'] || $filter['to'];
        return [
            'rows' => $rows,
            'hasrows' => !empty($rows),
            'states' => $states,
            'tools' => count($tools) > 2 ? $tools : [],
            'hastools' => count($tools) > 2,
            'q' => (string)$filter['q'],
            'from' => $filter['from'] ? self::day((int)$filter['from']) : '',
            'to' => $filter['to'] ? self::day((int)$filter['to']) : '',
            'today' => self::day($now),
            'action' => $base->out_omit_querystring(),
            'hidden' => array_map(
                fn($name, $value) => ['name' => $name, 'value' => $value],
                array_keys($keep = array_intersect_key(self::params($filter), array_flip(['tool', 'state']))),
                $keep
            ),
            'count' => $found['total'] ? get_string('sent:count', self::C, (object)['first' => page::number($first),
                'last' => page::number($last), 'total' => page::number($found['total'])]) : '',
            'none' => !$found['total'] ? get_string($asked ? 'sent:none:asked' : 'sent:none', self::C) : '',
            'clear' => $asked ? $base->out(false) : '',
            'cleardays' => $filter['from'] || $filter['to'] ? $url(['from' => 0, 'to' => 0, 'page' => 0]) : '',
            'newer' => $page > 0 ? $url(['page' => $page - 1]) : '',
            'older' => $last < $found['total'] ? $url(['page' => $page + 1]) : '',
            'paging' => $page > 0 || $last < $found['total'],
            'keep' => get_string('sent:keep', self::C, (int)(sent::KEEP / DAYSECS)),
        ];
    }

    /**
     * One mail as it went: its line, who and when, and its copy, drawn as its reader sees it, with its text and its
     * attachments.
     *
     * @param \stdClass $row
     * @param int $now
     * @param array $filter What the list was asked, to go back to it.
     * @param \moodle_url $base The page.
     * @return array
     */
    public static function letter(\stdClass $row, int $now, array $filter, \moodle_url $base): array {
        [$state, $kind, $said] = sent::state($row, $now);
        $copy = sent::read($row);
        $name = sent::names([$row])[(int)$row->id];
        $to = $name !== '' ? $name . ' <' . $row->email . '>' : (string)$row->email;
        $time = (int)($row->timesent ?: $row->timequeued);
        $facts = [['label' => get_string('sent:to', self::C), 'value' => $to]];
        if ($copy && $copy['from'] !== '') {
            $facts[] = ['label' => get_string('sent:from', self::C),
                'value' => $copy['fromname'] !== '' ? $copy['fromname'] . ' <' . $copy['from'] . '>' : $copy['from']];
        }
        if ($copy && $copy['replyto'] !== '' && $copy['replyto'] !== $copy['from']) {
            $facts[] = ['label' => get_string('sent:replyto', self::C), 'value' => $copy['replyto']];
        }
        if ($copy && $copy['bcc'] !== '') {
            $facts[] = ['label' => get_string('sent:bcc', self::C), 'value' => $copy['bcc']];
        }
        if ($copy && ($copy['copyto'] ?? '') !== '') {
            $facts[] = ['label' => get_string('sent:copyto', self::C), 'value' => $copy['copyto']];
        }
        $facts[] = ['label' => get_string('sent:tool', self::C), 'value' => self::tool_name((string)$row->component)];
        $facts[] = ['label' => get_string('sent:when', self::C),
            'value' => userdate($time, get_string('strftimedatetime', 'langconfig'))];
        if ((string)$row->way !== '') {
            $facts[] = ['label' => get_string('sent:way', self::C), 'value' => get_string('sent:way:' . (in_array(
                $row->way,
                ['relay', 'site', 'mailjet', sent::OWN],
                true
            ) ? $row->way : 'other'), self::C)];
        }
        if ((string)$row->messageid !== '') {
            $facts[] = ['label' => get_string('sent:messageid', self::C), 'value' => (string)$row->messageid, 'small' => true];
        }
        $files = [];
        foreach ($copy['files'] ?? [] as $file) {
            $stored = sent::file((string)($file['file'] ?? ''));
            $files[] = [
                'name' => (string)$file['name'],
                'size' => $stored ? display_size($stored->get_filesize()) : '',
                'url' => $stored && $stored->get_filearea() === sent::AREA ? \moodle_url::make_pluginfile_url(
                    \context_system::instance()->id,
                    self::C,
                    sent::AREA,
                    0,
                    '/',
                    $stored->get_filename(),
                    true
                )->out(false) : '',
            ];
        }
        $html = $copy && trim($copy['html']) !== '' ? self::drawn($copy) : '';
        $text = $copy ? trim((string)$copy['text']) : '';
        return [
            'back' => (new \moodle_url($base, self::params($filter)))->out(false),
            'subject' => trim((string)$row->subject) !== '' ? (string)$row->subject : get_string('sent:nosubject', self::C),
            'state' => $state,
            'quiet' => self::quiet($state, $said),
            'statelabel' => get_string('sent:state:' . $state, self::C),
            'why' => self::why($state, $kind, $said),
            'said' => $said,
            'facts' => $facts,
            'hascopy' => $copy !== null,
            'nocopy' => $copy === null ? get_string(
                $time < $now - sent::KEEP ? 'sent:nocopy:old' : 'sent:nocopy',
                self::C,
                (int)(sent::KEEP / DAYSECS)
            ) : '',
            'html' => $html,
            'hashtml' => $html !== '',
            'text' => $text,
            'hastext' => $text !== '',
            'both' => $html !== '' && $text !== '',
            'files' => $files,
            'hasfiles' => !empty($files),
        ];
    }

    /**
     * What a tool is called: its name if it is a plugin of the site, the name a program gave itself if not.
     *
     * @param string $component
     * @return string
     */
    public static function tool_name(string $component): string {
        if ($component === '') {
            return get_string('sent:tool:none', self::C);
        }
        if (preg_match('/^[a-z]+_[a-z0-9_]+$/', $component)) {
            // A plugin: its name, or «Oksigenia …» for one of the house that this site does not have.
            return page::plugin_name($component);
        }
        return \core_text::strtoupper(\core_text::substr($component, 0, 1)) . \core_text::substr($component, 1);
    }

    /**
     * Whether a mail that did not go did what it had to: its person left these mails. Not a failure, not in red.
     *
     * @param string $state
     * @param string $said
     * @return bool
     */
    private static function quiet(string $state, string $said): bool {
        return $state === 'failed' && trim($said) === 'optedout';
    }

    /**
     * Why a mail is in its state, in words: what came back, why it did not go, or why it waits.
     *
     * @param string $state
     * @param string $kind
     * @param string $said
     * @return string
     */
    private static function why(string $state, string $kind, string $said): string {
        $manager = get_string_manager();
        if ($state === 'bounced') {
            return get_string('sent:why:' . (in_array($kind, ['bounce', 'failed', 'refused', 'blocked'], true) ? $kind
                : 'bounce'), self::C);
        }
        if ($state === 'failed') {
            // What the line says of what it did not send; anything else, as the way said it.
            $code = strtolower(trim((string)strtok($said . ' ', ' :')));
            return in_array($code, ['bad', 'optedout', 'unreadable'], true) && trim($said) === $code
                ? get_string('sent:why:' . $code, self::C) : get_string('sent:why:notsent', self::C, $said !== '' ? $said : '-');
        }
        if ($state === 'queued') {
            $key = 'sent:why:wait' . preg_replace('/[^a-z]/', '', $kind);
            return $manager->string_exists($key, self::C) ? get_string($key, self::C) : get_string('sent:why:wait', self::C);
        }
        return '';
    }

    /**
     * The HTML of a copy as its reader saw it: its pictures inside, and its links as text.
     *
     * @param array $copy
     * @return string
     */
    private static function drawn(array $copy): string {
        $html = (string)$copy['html'];
        foreach ($copy['images'] ?? [] as $image) {
            $file = sent::file((string)($image['file'] ?? ''));
            if (!$file || $file->get_filesize() > self::DRAWN || (string)($image['cid'] ?? '') === '') {
                continue;
            }
            $data = 'data:' . ($image['mime'] ?: $file->get_mimetype()) . ';base64,' . base64_encode($file->get_content());
            $html = str_replace('cid:' . $image['cid'], $data, $html);
        }
        // Its links without their address: they are its reader's (a family's link and PIN), not to be opened from here.
        $html = (string)preg_replace('~(<a\b[^>]*?)\s+href\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', '$1', $html);
        $base = '<base target="_blank">';
        if (preg_match('/<head[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE)) {
            $at = $match[0][1] + strlen($match[0][0]);
            return substr($html, 0, $at) . $base . substr($html, $at);
        }
        return $base . $html;
    }

    /**
     * A day as the date fields take it, in the time of the person.
     *
     * @param int $time
     * @return string
     */
    private static function day(int $time): string {
        return userdate($time, '%Y-%m-%d', 99, false, false);
    }
}
