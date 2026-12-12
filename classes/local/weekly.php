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
 * «The week» of the channel: one message a week, for a site that wants its channel for information and nothing else. It
 * goes on the eve of the first day with class of the week, at its hour (18:00, so on Sunday, or on the last day of a long
 * weekend), with the agenda of the week first and then what the plugins post for it, such as the menu, each with its
 * heading. The agenda is the one a person writes for that week, if there is one, or the events of the calendar. A
 * drawing can go on top of it: the one of every week, or the one of a week, which goes instead (one for the holidays).
 *
 * The posts the site says go in it (its parts) do not go out by themselves: they wait as «part» and, once «The week» is
 * out, they are «merged». A part of a week without «The week» (a holiday) expires with its week. Urgent posts always go out
 * by themselves.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class weekly {
    /** Its kind of post. */
    public const KIND = 'weekly';

    /** The plugin. */
    private const COMPONENT = 'local_oksigeniamarandu';

    /** How long before it goes it is ready in the queue, so that the page and the plugins can see it. */
    private const AHEAD = 3 * DAYSECS;

    /** Until when it is worth posting it: the morning of its first day with class. */
    private const LATE = 12 * HOURSECS;

    /** How many sections it has at most, with the agenda. */
    private const MAX_SECTIONS = 6;

    /** How long its footer can be: one line, so that the message does not grow. */
    private const FOOTER_LENGTH = 300;

    /** The line that ends the agenda and starts its footer; with «whatsapp» after it, a footer only for WhatsApp. */
    private const SEPARATOR = '/^\s*-{3,}\s*(whatsapp)?\s*$/iu';

    /** The file area of its drawing: item 0, the one of every week; the Monday of a week as a number (Ymd), its own. */
    public const AREA = 'weekly';

    /** The largest drawing it takes, as Telegram takes a photo. */
    private const IMAGE_BYTES = 10485760;

    /**
     * Whether the channel goes with «The week».
     *
     * @return bool
     */
    public static function is_on(): bool {
        return !empty(get_config(self::COMPONENT, 'channelweekly'));
    }

    /**
     * Switches «The week» on or off. On, what waits to go out and is a part goes into it; off, the parts that wait go out
     * by themselves again, as the site says for their kind.
     *
     * @param bool $on Whether it goes.
     * @param int|null $now The time, for the tests.
     */
    public static function set_on(bool $on, ?int $now = null): void {
        global $DB;
        set_config('channelweekly', (int)$on, self::COMPONENT);
        if ($on) {
            self::absorb($now ?? time());
            return;
        }
        foreach ($DB->get_records(channel::TABLE, ['status' => 'part']) as $post) {
            $policy = channel::policy($post->component . '/' . $post->kind);
            $DB->update_record(channel::TABLE, (object)['id' => $post->id,
                'status' => $policy === 'off' ? 'cancelled' : ($policy === 'auto' ? 'ready' : 'review'),
                'timereview' => null, 'timemodified' => $now ?? time()]);
        }
        work::changed();
    }

    /**
     * The kinds of post that go in it: the ones the site says, as "component/kind".
     *
     * @return string[]
     */
    public static function parts(): array {
        $setting = (string)get_config(self::COMPONENT, 'channelweeklyparts');
        $kinds = channel::kinds();
        return array_values(array_filter(array_unique(array_map('trim', explode(',', $setting))), function ($key) use ($kinds) {
            return isset($kinds[$key]) && $key !== self::COMPONENT . '/' . self::KIND;
        }));
    }

    /**
     * Saves the kinds of post that go in it.
     *
     * @param string[] $keys "component/kind", as channel::kinds() gives them.
     * @return string[] The ones it kept: the others are not declared.
     */
    public static function set_parts(array $keys): array {
        $kinds = channel::kinds();
        $kept = array_values(array_filter(array_unique(array_map('trim', $keys)), function ($key) use ($kinds) {
            return isset($kinds[$key]) && $key !== self::COMPONENT . '/' . self::KIND;
        }));
        set_config('channelweeklyparts', implode(',', $kept), self::COMPONENT);
        return $kept;
    }

    /**
     * Whether a post goes in «The week» instead of by itself.
     *
     * @param string $key Its kind, "component/kind".
     * @param bool $urgent Whether it is urgent: those always go by themselves.
     * @return bool
     */
    public static function holds(string $key, bool $urgent): bool {
        return !$urgent && self::is_on() && in_array($key, self::parts(), true);
    }

    /**
     * Its title: the one of the site, or «The week».
     *
     * @return string
     */
    public static function title(): string {
        $title = trim((string)get_config(self::COMPONENT, 'channelweeklytitle'));
        return $title !== '' ? $title : get_string('channel:weekly:title', self::COMPONENT);
    }

    /**
     * The agenda a person wrote for a week, which goes instead of the events of the calendar. Each line is an item; a
     * first line with the title of the agenda, and the marks of a list, are left out. A line of three dashes ends the
     * agenda: the line after it is its footer, the last line of the message, after the parts (such as the article of the
     * month); «--- whatsapp» makes it a footer only for the text of the channel of WhatsApp. Without that line, the week
     * has no footer.
     *
     * @param string $monday The Monday of the week, Y-m-d.
     * @param string $text The agenda; empty to go back to the calendar.
     * @param int|null $now The time, for the tests.
     * @return string[] The lines it kept.
     */
    public static function set_agenda(string $monday, string $text, ?int $now = null): array {
        $heading = self::plain(get_string('channel:cal:weektitle', self::COMPONENT));
        $lines = [];
        $footer = null;
        foreach (preg_split('/\R/u', $text) as $line) {
            if ($footer === null && preg_match(self::SEPARATOR, (string)$line, $match)) {
                $footer = ['text' => '', 'whatsapp' => !empty($match[1])];
                continue;
            }
            if ($footer !== null) {
                // One line: what comes after it is left out.
                $footer['text'] = $footer['text'] !== '' ? $footer['text']
                    : \core_text::substr(clean_param(trim((string)$line), PARAM_TEXT), 0, self::FOOTER_LENGTH);
                continue;
            }
            $line = trim(preg_replace('/^\s*(?:[-*\x{2022}\x{00B7}\x{2013}]\s*)/u', '', (string)$line));
            if ($line === '' || (!$lines && self::plain($line) === $heading)) {
                continue;
            }
            $lines[] = clean_param($line, PARAM_TEXT);
        }
        // Only the weeks still to come are kept.
        $since = calendar::monday(($now ?? time()) - WEEKSECS);
        $keep = function (array $weeks) use ($since): array {
            return array_filter($weeks, function ($day) use ($since) {
                return $day >= $since;
            }, ARRAY_FILTER_USE_KEY);
        };
        $agendas = self::agendas();
        if ($lines) {
            $agendas[$monday] = $lines;
        } else {
            unset($agendas[$monday]);
        }
        set_config('channelweeklyagenda', json_encode($keep($agendas), JSON_UNESCAPED_UNICODE), self::COMPONENT);
        $footers = self::footers();
        if ($footer !== null && $footer['text'] !== '') {
            $footers[$monday] = $footer;
        } else {
            unset($footers[$monday]);
        }
        set_config('channelweeklyfooter', json_encode($keep($footers), JSON_UNESCAPED_UNICODE), self::COMPONENT);
        return $lines;
    }

    /**
     * The footer written for a week, if there is one.
     *
     * @param string $monday The Monday of the week, Y-m-d.
     * @return array|null With text and whatsapp (true if it goes only in the text of the channel of WhatsApp).
     */
    public static function footer(string $monday): ?array {
        $footer = self::footers()[$monday] ?? null;
        if (!is_array($footer) || trim((string)($footer['text'] ?? '')) === '') {
            return null;
        }
        return ['text' => trim((string)$footer['text']), 'whatsapp' => !empty($footer['whatsapp'])];
    }

    /**
     * The agenda written for a week, if there is one.
     *
     * @param string $monday The Monday of the week, Y-m-d.
     * @return string[]|null
     */
    public static function agenda(string $monday): ?array {
        $lines = self::agendas()[$monday] ?? null;
        return is_array($lines) && $lines ? array_values($lines) : null;
    }

    /**
     * Sets the drawing that goes on top of «The week»: the one of every week, or the one of a week, which goes instead of
     * it that week. A PNG or a JPEG, as Telegram takes a photo. The drawings of the weeks that are over go.
     *
     * @param string|null $bytes The drawing; null to take it away (a week without its own has the one of every week).
     * @param string $monday The Monday of its week, Y-m-d; empty for every week.
     * @param bool $ai Whether it was made or edited with artificial intelligence: WhatsApp asks to label it in a channel.
     * @param int|null $now The time, for the tests.
     * @return string|null The name it keeps it with; null if it took it away.
     * @throws \invalid_parameter_exception If it is not a PNG or a JPEG that Telegram takes as a photo.
     */
    public static function set_image(?string $bytes, string $monday = '', bool $ai = false, ?int $now = null): ?string {
        $name = null;
        if ($bytes !== null) {
            $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            $size = @getimagesizefromstring($bytes);
            // Telegram: 10 MB, width and height together up to 10000 and one up to 20 times the other.
            if (
                !in_array($type, ['image/png', 'image/jpeg'], true) || strlen($bytes) > self::IMAGE_BYTES || !$size
                || $size[0] + $size[1] > 10000 || max($size[0], $size[1]) > 20 * max(1, min($size[0], $size[1]))
            ) {
                throw new \invalid_parameter_exception('The drawing has to be a PNG or a JPEG of 10 MB at most');
            }
            // A new name for each drawing, so that no page keeps showing the one before.
            $name = 'drawing-' . substr(sha1($bytes), 0, 8) . ($type === 'image/png' ? '.png' : '.jpg');
        }
        $context = \context_system::instance();
        $fs = get_file_storage();
        $item = self::image_item($monday);
        $flags = self::image_flags();
        $fs->delete_area_files($context->id, self::COMPONENT, self::AREA, $item);
        unset($flags[$item]);
        $since = self::image_item(calendar::monday(($now ?? time()) - WEEKSECS));
        foreach ($fs->get_area_files($context->id, self::COMPONENT, self::AREA, false, 'itemid', false) as $file) {
            if ($file->get_itemid() && $file->get_itemid() < $since) {
                unset($flags[$file->get_itemid()]);
                $file->delete();
            }
        }
        if ($name !== null) {
            $fs->create_file_from_string(['contextid' => $context->id, 'component' => self::COMPONENT,
                'filearea' => self::AREA, 'itemid' => $item, 'filepath' => '/', 'filename' => $name], $bytes);
            if ($ai) {
                $flags[$item] = 1;
            }
        }
        set_config('channelweeklyimageai', json_encode($flags), self::COMPONENT);
        return $name;
    }

    /**
     * The drawing of a week: its own, or else the one of every week.
     *
     * @param string $monday The Monday of the week, Y-m-d.
     * @return array|null With url (of this site), name, own (true if it is the one of that week) and ai; null without one.
     */
    public static function image(string $monday): ?array {
        $context = \context_system::instance();
        $fs = get_file_storage();
        foreach (array_unique([self::image_item($monday), 0]) as $item) {
            $files = $fs->get_area_files($context->id, self::COMPONENT, self::AREA, $item, 'id', false);
            if ($files) {
                $file = reset($files);
                $url = \moodle_url::make_pluginfile_url(
                    $context->id,
                    self::COMPONENT,
                    self::AREA,
                    $item,
                    '/',
                    $file->get_filename()
                );
                return ['url' => $url->out(false), 'name' => $file->get_filename(), 'own' => $item !== 0,
                    'ai' => !empty(self::image_flags()[$item])];
            }
        }
        return null;
    }

    /**
     * Prepares the next «The week», from three days before it goes, with what there is: it follows the changes of its
     * parts and of its agenda until it goes. Before that, it takes in the parts that still wait to go by themselves, and
     * lets the parts of the weeks that are over expire.
     *
     * @param int|null $now The time, for the tests.
     * @return array Counts: weekly (1 if it was prepared or changed), absorbed and expired.
     */
    public static function prepare(?int $now = null): array {
        $now = $now ?? time();
        $counts = ['weekly' => 0, 'absorbed' => 0, 'expired' => 0];
        if (!self::is_on() || !channel::is_ready()) {
            return $counts;
        }
        $counts['absorbed'] = self::absorb($now);
        $counts['expired'] = self::expire($now);
        $next = calendar::next_week($now);
        if (!$next || $now < $next->at - self::AHEAD) {
            return $counts;
        }
        $key = self::KIND . '-' . str_replace('-', '', $next->monday);
        $content = self::content($next);
        if ($content === null) {
            $counts['weekly'] += channel::cancel(self::COMPONENT, self::KIND, $key, true) ? 1 : 0;
            return $counts;
        }
        $counts['weekly'] += (int)(bool)channel::post(
            self::COMPONENT,
            self::KIND,
            $content,
            $next->at,
            false,
            $key,
            $next->start + self::LATE,
            $now
        );
        return $counts;
    }

    /**
     * «The week» went out: its parts are merged in it.
     *
     * @param \stdClass $post The post of «The week».
     * @param int $now The time.
     */
    public static function published(\stdClass $post, int $now): void {
        global $DB;
        $monday = self::monday_of_key((string)$post->sourcekey);
        if ($monday === null) {
            return;
        }
        foreach (self::parts_of($monday) as $part) {
            $DB->update_record(channel::TABLE, (object)['id' => $part->id, 'status' => 'merged', 'timepublished' => $now,
                'timemodified' => $now]);
        }
    }

    /**
     * How a part looks from outside, for the plugin that posted it: waiting, as ready, until the time «The week» goes;
     * merged, as published.
     *
     * @param \stdClass $post The post.
     * @return array|null Status and time; null if it is not a part.
     */
    public static function state(\stdClass $post): ?array {
        global $DB;
        if ($post->status === 'merged') {
            return ['status' => 'published', 'time' => $post->timepublished ? (int)$post->timepublished : null];
        }
        if ($post->status !== 'part') {
            return null;
        }
        $weekly = $DB->get_record_select(
            channel::TABLE,
            "component = :component AND kind = :kind AND sourcekey = :sourcekey AND status IN ('review', 'ready')",
            ['component' => self::COMPONENT, 'kind' => self::KIND,
                'sourcekey' => self::KIND . '-' . str_replace('-', '', self::week_of($post))],
            'id, timeplanned',
            IGNORE_MULTIPLE
        );
        return ['status' => 'ready', 'time' => $weekly ? (int)$weekly->timeplanned : null];
    }

    /**
     * What the next «The week» would be, to see it before it goes.
     *
     * @param int|null $now The time, for the tests.
     * @return \stdClass|null With monday, first, at, agenda (whether a person wrote it) and content (null if it has nothing
     *                        to say); null if none of the next weeks has class.
     */
    public static function next(?int $now = null): ?\stdClass {
        $next = calendar::next_week($now ?? time());
        if (!$next) {
            return null;
        }
        $next->agenda = self::agenda($next->monday) !== null;
        $next->content = self::content($next);
        return $next;
    }

    /**
     * Its content: the title, the agenda and each part of its week, with the button of the first part that has one, the
     * footer of the week, if it has one (wafooter if it goes only in the text of the channel of WhatsApp), and its drawing
     * on top, if it has one.
     *
     * @param \stdClass $next The week, as calendar::next_week() gives it.
     * @return array|null Null if it has nothing to say.
     */
    private static function content(\stdClass $next): ?array {
        $sections = [];
        $agenda = self::agenda($next->monday) ?? $next->lines;
        if ($agenda) {
            $sections[] = ['title' => get_string('channel:cal:weektitle', self::COMPONENT), 'lines' => $agenda];
        }
        $button = [];
        foreach (self::parts_of($next->monday) as $part) {
            $content = json_decode($part->content, true) ?: [];
            $section = array_filter([
                'title' => (string)($content['title'] ?? ''),
                'lines' => (array)($content['lines'] ?? []),
                'text' => (array)($content['text'] ?? []),
            ]);
            if (!empty($section['lines']) || !empty($section['text'])) {
                $sections[] = $section;
            }
            if (!$button && !empty($content['url'])) {
                $button = ['url' => $content['url'], 'label' => (string)($content['label'] ?? '')];
                if (array_key_exists('utm', $content) && !$content['utm']) {
                    $button['utm'] = false;
                }
            }
        }
        if (!$sections) {
            return null;
        }
        $footer = self::footer($next->monday);
        $footer = $footer === null ? [] : [($footer['whatsapp'] ? 'wafooter' : 'footer') => $footer['text']];
        // Its drawing, on top of everything.
        $image = self::image($next->monday);
        $image = $image === null ? [] : array_filter(['image' => $image['url'], 'imagetop' => true, 'ai' => $image['ai']]);
        return ['title' => self::title(), 'sections' => array_slice($sections, 0, self::MAX_SECTIONS)] + array_filter(
            $button,
            function ($value) {
                return $value !== '';
            }
        ) + $footer + $image;
    }

    /**
     * The parts that wait for a week, in the order they would have gone.
     *
     * @param string $monday The Monday of the week, Y-m-d.
     * @return \stdClass[]
     */
    private static function parts_of(string $monday): array {
        global $DB;
        $parts = $DB->get_records(channel::TABLE, ['status' => 'part'], 'timeplanned, id');
        return array_values(array_filter($parts, function (\stdClass $part) use ($monday) {
            return self::week_of($part) === $monday;
        }));
    }

    /**
     * The week a part is for: a post of the weekend is for the week after it, such as the menu of Sunday.
     *
     * @param \stdClass $part The part.
     * @return string Its Monday, Y-m-d.
     */
    private static function week_of(\stdClass $part): string {
        return calendar::monday((int)$part->timeplanned + 2 * DAYSECS);
    }

    /**
     * The posts of the kinds that go in it, still waiting to go by themselves, go in it; and «This week» of the calendar,
     * which it already has, does not go.
     *
     * @param int $now The time.
     * @return int How many it took in.
     */
    private static function absorb(int $now): int {
        global $DB;
        $count = 0;
        $parts = self::parts();
        $waiting = $DB->get_records_select(channel::TABLE, "status IN ('review', 'ready') AND urgent = 0");
        foreach ($waiting as $post) {
            $key = $post->component . '/' . $post->kind;
            if ($key === self::COMPONENT . '/' . calendar::WEEK) {
                $DB->update_record(channel::TABLE, (object)['id' => $post->id, 'status' => 'cancelled', 'timemodified' => $now]);
                $count++;
            } else if (in_array($key, $parts, true)) {
                $DB->update_record(channel::TABLE, (object)['id' => $post->id, 'status' => 'part', 'timereview' => null,
                    'timemodified' => $now]);
                $count++;
            }
        }
        if ($count) {
            work::changed();
        }
        return $count;
    }

    /**
     * The parts of the weeks that are over without «The week», such as a holiday, expire.
     *
     * @param int $now The time.
     * @return int How many.
     */
    private static function expire(int $now): int {
        global $DB;
        $count = 0;
        $thisweek = calendar::monday($now);
        foreach ($DB->get_records(channel::TABLE, ['status' => 'part']) as $part) {
            if (self::week_of($part) < $thisweek) {
                $DB->update_record(channel::TABLE, (object)['id' => $part->id, 'status' => 'expired', 'timemodified' => $now]);
                $count++;
            }
        }
        return $count;
    }

    /**
     * The agendas written, by Monday.
     *
     * @return array
     */
    private static function agendas(): array {
        $agendas = json_decode((string)get_config(self::COMPONENT, 'channelweeklyagenda'), true);
        return is_array($agendas) ? $agendas : [];
    }

    /**
     * The item of the drawing of a week in its file area.
     *
     * @param string $monday The Monday of the week, Y-m-d; empty for every week.
     * @return int
     */
    private static function image_item(string $monday): int {
        return $monday === '' ? 0 : (int)str_replace('-', '', $monday);
    }

    /**
     * Which drawings were made with artificial intelligence, by their item.
     *
     * @return array
     */
    private static function image_flags(): array {
        $flags = json_decode((string)get_config(self::COMPONENT, 'channelweeklyimageai'), true);
        return is_array($flags) ? $flags : [];
    }

    /**
     * The footers written, by Monday.
     *
     * @return array
     */
    private static function footers(): array {
        $footers = json_decode((string)get_config(self::COMPONENT, 'channelweeklyfooter'), true);
        return is_array($footers) ? $footers : [];
    }

    /**
     * The Monday of the key of a «The week».
     *
     * @param string $key weekly-YYYYMMDD.
     * @return string|null Y-m-d.
     */
    private static function monday_of_key(string $key): ?string {
        return preg_match('/^' . self::KIND . '-(\d{4})(\d{2})(\d{2})$/', $key, $m) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
    }

    /**
     * A text to compare: in small letters, without accents or signs.
     *
     * @param string $text The text.
     * @return string
     */
    private static function plain(string $text): string {
        $text = \core_text::strtolower(\core_text::specialtoascii($text));
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $text));
    }
}
