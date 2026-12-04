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
 * Scheduled tasks of local_oksigeniamarandu.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        // The queue of notices: every minute, so that a notice leaves as soon as the limits let it.
        'classname' => 'local_oksigeniamarandu\task\send_queue',
        'minute' => '*',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // The numbers of the family records, checked once a day besides its events: a phone that changed, an adult gone.
        'classname' => 'local_oksigeniamarandu\task\check_family',
        'minute' => 'R',
        'hour' => '3',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // The links of the plugins that were uninstalled, forgotten once a day.
        'classname' => 'local_oksigeniamarandu\task\forget_uninstalled',
        'minute' => 'R',
        'hour' => '4',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // The calendar of the channel: every hour, so that its posts are ready a few days before and follow its changes.
        'classname' => 'local_oksigeniamarandu\task\channel_calendar',
        'minute' => 'R',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    // The templates of the new notices of the plugins, and the new texts of those that changed, to Meta: every hour.
    [
        'classname' => 'local_oksigeniamarandu\task\sync_templates',
        'minute' => 'R',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    // The sky over the place of the site: every hour, so that its posts are ready the same afternoon.
    [
        'classname' => 'local_oksigeniamarandu\task\channel_sky',
        'minute' => 'R',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    // The official weather warnings of the place of the site, every quarter of an hour.
    [
        'classname' => 'local_oksigeniamarandu\task\channel_weather',
        'minute' => '*/15',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    // What WhatsApp costs this month, as Meta counts it, every hour.
    [
        'classname' => 'local_oksigeniamarandu\task\spend_refresh',
        'minute' => 'R',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // The index of the conversations of the team, every minute, also when nobody has the page open.
        'classname' => 'local_oksigeniamarandu\task\chat_sync',
        'blocking' => 0,
        'minute' => '*',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // The mails that wait (a send to many, what Mailjet could not take a while), every minute.
        'classname' => 'local_oksigeniamarandu\task\send_mail',
        'blocking' => 0,
        'minute' => '*',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // The suggestions: what waits to go to Oksigenia, what Oksigenia has, and the summary of the ideas from 8:00.
        'classname' => 'local_oksigeniamarandu\task\proposal_round',
        'blocking' => 0,
        'minute' => '20',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // The mailboxes of the tools with an address of their own: the answers to their mails, every five minutes.
        'classname' => 'local_oksigeniamarandu\task\read_inboxes',
        'blocking' => 0,
        'minute' => '*/5',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // The votes of the groups: those whose time is up, or where everybody voted, close and send their result.
        'classname' => 'local_oksigeniamarandu\task\votes_close',
        'blocking' => 0,
        'minute' => '*',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
];
