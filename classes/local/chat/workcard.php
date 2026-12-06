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

use local_oksigeniamarandu\local\names;
use local_oksigeniamarandu\local\work;

/**
 * The card of the conversations in «Your work» (the dashboard of the block Tembiapo and of the app): what waits for
 * this person, and what has waited too long, counting only the hours of the department of each conversation. Each line
 * says how many things wait in it (count), for the bubble of the door; a line about one that another line counts already
 * (one that waits too long, one passed on) says 0, so that nothing counts twice.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class workcard {
    /** The plugin. */
    private const COMPONENT = 'local_oksigeniamarandu';

    /** From how long a wait is urgent, in the hours of the team. */
    public const URGENT = 4 * HOURSECS;

    /**
     * The card of a user, if they are a person of the conversations.
     *
     * @param int $userid The user.
     * @param int|null $now The time, for the tests.
     * @return array|null As the dashboard takes it, or null.
     */
    public static function for_user(int $userid, ?int $now = null): ?array {
        global $DB;
        if (!chatwoot::is_configured()) {
            return null;
        }
        try {
            $viewer = viewer::for_user(\core_user::get_user($userid));
            if (!$viewer || $viewer->readonly) {
                return null;
            }
            $byteam = hours::by_team($now);
            $site = hours::of_site($now);
            $mytimes = hours::of_viewer($viewer, $now);
        } catch (\moodle_exception $e) {
            return self::unasked($userid, $now ?? time());
        }
        $now = $now ?? time();
        $page = new \moodle_url('/local/oksigeniamarandu/chat.php');
        $unknown = mirror::unknown_since($now);
        [$where, $params] = $viewer->where();
        $rows = $DB->get_records_sql("SELECT c.* FROM {" . mirror::TABLE . "} c
                                       WHERE $where AND c.status <> 'resolved' AND c.status <> 'snoozed' AND c.waitsince > 0
                                    ORDER BY c.waitsince ASC", $params);
        $mine = [];
        $unassigned = [];
        foreach ($rows as $row) {
            if ((int)$row->assigneeid === $viewer->agent['id']) {
                $mine[] = $row;
            } else if (!$row->assigneeid && (!$viewer->teams || in_array((int)$row->teamid, $viewer->teams))) {
                $unassigned[] = $row;
            }
        }

        $figures = [];
        if ($mine) {
            $figures[] = count($mine) === 1 ? get_string('chat:work:mineone', self::COMPONENT)
                : get_string('chat:work:mine', self::COMPONENT, count($mine));
        }
        if ($unassigned) {
            $figures[] = get_string('chat:work:unassigned', self::COMPONENT, count($unassigned));
        }
        if ($unknown !== null) {
            $figures[] = self::unchecked($unknown, $now);
        } else if (!$figures) {
            $figures[] = get_string('chat:work:nothing', self::COMPONENT);
        }
        // Out of hours: all the departments of the person, and when the first opens.
        $opens = hours::first_opening($mytimes, $now);
        if ($opens > 0) {
            // Every department keeps the time zone of the inbox: any of them says when.
            $figures[] = get_string('chat:work:closed', self::COMPONENT, reset($mytimes)->say_when($opens, $now));
        }

        $alerts = $unknown !== null ? [self::alert($page, $unknown, $now)] : [];
        // How long each one has waited, in the hours of its department.
        $waited = function ($row) use ($byteam, $site, $now) {
            return ($byteam[(int)$row->teamid] ?? $site)->waited((int)$row->waitsince, $now);
        };
        $late = array_filter(array_merge($mine, $unassigned), function ($row) use ($waited) {
            return $waited($row) >= self::URGENT;
        });
        if (count($late) === 1) {
            $row = reset($late);
            $alerts[] = ['text' => get_string('chat:work:lateone', self::COMPONENT, (object)[
                'name' => $row->name !== '' ? $row->name : '+' . $row->phone,
                'hours' => intdiv($waited($row), HOURSECS),
            ]), 'url' => (new \moodle_url($page, ['c' => $row->cwid]))->out(false), 'level' => 'urgent',
                'due' => (int)$row->waitsince, 'count' => 0];
        } else if ($late) {
            $teams = array_unique(array_map(function ($row) {
                return (int)$row->teamid;
            }, $late));
            $url = count($teams) === 1 ? new \moodle_url($page, ['b' => 'team-' . reset($teams)]) : $page;
            $alerts[] = ['text' => get_string('chat:work:latemany', self::COMPONENT, count($late)),
                'url' => $url->out(false), 'level' => 'urgent', 'due' => (int)reset($late)->waitsince, 'count' => 0];
        }
        if ($mine) {
            $text = count($mine) === 1 ? get_string('chat:work:minelineone', self::COMPONENT)
                : get_string('chat:work:mineline', self::COMPONENT, count($mine));
            // Only one: the line opens it, not the list.
            $url = count($mine) === 1 ? ['c' => reset($mine)->cwid] : ['b' => 'mine'];
            $alerts[] = ['text' => $text, 'url' => (new \moodle_url($page, $url))->out(false), 'level' => work::level('attend'),
                'count' => count($mine)];
        }
        if ($unassigned) {
            $url = count($unassigned) === 1 ? ['c' => reset($unassigned)->cwid] : ['b' => 'unassigned'];
            $alerts[] = ['text' => get_string('chat:work:unassignedline', self::COMPONENT, count($unassigned)),
                'url' => (new \moodle_url($page, $url))->out(false), 'level' => work::level('attend'),
                'count' => count($unassigned)];
        }
        $passed = $DB->get_records_select(
            mirror::TABLE,
            "passedto = :me AND passedat > :since AND passedby <> :userid
            AND status <> 'resolved' AND status <> 'snoozed'",
            ['me' => $viewer->agent['id'], 'since' => $now - DAYSECS, 'userid' => $userid],
            'passedat DESC',
            '*',
            0,
            3
        );
        $teams = directory::teams();
        $counted = array_flip(array_map(fn($row) => (int)$row->cwid, array_merge($mine, $unassigned)));
        foreach ($passed as $row) {
            $by = \core_user::get_user((int)$row->passedby);
            $alerts[] = ['text' => get_string('chat:work:passed', self::COMPONENT, (object)[
                'by' => names::call($by ?: null),
                'team' => $teams[(int)$row->teamid]['name'] ?? '',
            ]), 'url' => (new \moodle_url($page, ['c' => $row->cwid]))->out(false), 'level' => work::level('attend'),
                'count' => isset($counted[(int)$row->cwid]) ? 0 : 1];
        }

        return [
            'key' => self::COMPONENT . '-chat',
            'title' => get_string('chat:work:title', self::COMPONENT),
            'url' => $page->out(false),
            'status' => implode(', ', $figures),
            'alerts' => $alerts,
            'actions' => [
                ['label' => get_string('chat:work:actionmine', self::COMPONENT),
                    'url' => (new \moodle_url($page, ['b' => 'mine']))->out(false)] + ($mine ? ['count' => count($mine)] : []),
                ['label' => get_string('chat:work:actionunassigned', self::COMPONENT),
                    'url' => (new \moodle_url($page, ['b' => 'unassigned']))->out(false)]
                    + ($unassigned ? ['count' => count($unassigned)] : []),
            ],
        ];
    }

    /**
     * The card when not even who is who could be asked: the door stays, and says it, for whoever has used the
     * conversations. Without it, the card would go as if there were nothing.
     *
     * @param int $userid The user.
     * @param int $now The time.
     * @return array|null
     */
    protected static function unasked(int $userid, int $now): ?array {
        global $DB;
        if (
            !has_capability('local/oksigeniamarandu:chat', \context_system::instance(), $userid)
            || !$DB->record_exists(viewer::SEEN, ['userid' => $userid])
        ) {
            return null;
        }
        $page = new \moodle_url('/local/oksigeniamarandu/chat.php');
        $since = mirror::unknown_since($now) ?? (int)get_config('local_oksigeniamarandu', 'chatsynced');
        return [
            'key' => self::COMPONENT . '-chat',
            'title' => get_string('chat:work:title', self::COMPONENT),
            'url' => $page->out(false),
            'status' => self::unchecked($since, $now),
            'alerts' => [self::alert($page, $since, $now)],
            'actions' => [],
        ];
    }

    /**
     * That it is not known whether somebody waits, and since when.
     *
     * @param int $since Since when; 0 if it was never read.
     * @param int $now The time.
     * @return string
     */
    protected static function unchecked(int $since, int $now): string {
        return $since ? get_string('chat:work:unchecked', self::COMPONENT, self::moment($since, $now))
            : get_string('chat:work:uncheckednever', self::COMPONENT);
    }

    /**
     * The line of that, among what is to be sorted out today.
     *
     * @param \moodle_url $page The page of the conversations.
     * @param int $since Since when; 0 if it was never read.
     * @param int $now The time.
     * @return array
     */
    protected static function alert(\moodle_url $page, int $since, int $now): array {
        // Not something that waits, but that it is not known: it does not count, and it is to look at.
        return ['text' => $since ? get_string('chat:work:uncheckedline', self::COMPONENT, self::moment($since, $now))
            : get_string('chat:work:uncheckedlinenever', self::COMPONENT), 'url' => $page->out(false),
            'level' => work::level('review'), 'count' => 0];
    }

    /**
     * A moment as one says it: the time, if it was today; the day too, if not.
     *
     * @param int $time The moment.
     * @param int $now The time.
     * @return string
     */
    protected static function moment(int $time, int $now): string {
        $today = userdate($time, '%Y%j') === userdate($now, '%Y%j');
        return get_string(
            $today ? 'chat:work:sincetime' : 'chat:work:sinceday',
            self::COMPONENT,
            userdate($time, get_string($today ? 'strftimetime24' : 'strftimedatetimeshort', 'langconfig'))
        );
    }
}
