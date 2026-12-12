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
 * The channel of Telegram of the organization from the command line: what goes in it by itself, «The week» (one message a
 * week with the agenda and what the tools post for it), the agenda a person writes for a week and the drawing on top.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_oksigeniamarandu\local\channel;
use local_oksigeniamarandu\local\calendar;
use local_oksigeniamarandu\local\watext;
use local_oksigeniamarandu\local\weekly;

[$options, $unrecognised] = cli_get_params([
    'help' => false,
    'kinds' => null,
    'weekly' => null,
    'weekly-title' => null,
    'weekly-parts' => null,
    'weekly-hour' => null,
    'agenda-file' => null,
    'weekly-image' => null,
    'week-image' => null,
    'image-ai' => false,
    'week' => null,
    'status' => false,
], ['h' => 'help']);

if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognised)));
}

$nothing = $options['kinds'] === null && $options['weekly'] === null && $options['weekly-title'] === null
    && $options['weekly-parts'] === null && $options['weekly-hour'] === null && $options['agenda-file'] === null
    && $options['weekly-image'] === null && $options['week-image'] === null;
if ($options['help'] || ($nothing && !$options['status'])) {
    echo "The channel of Telegram of the organization in Oksigenia Marandu.

Options:
--kinds=LIST           What each kind of post does, comma separated: component/kind=auto (it goes by itself),
                       review (whoever reviews says) or off, which also takes back what of it waits to go out.
                       --status lists the kinds.
--weekly=0|1           «The week»: one message a week, on the eve of the first day with class, with the agenda and
                       the posts of --weekly-parts, which then wait for it instead of going by themselves.
--weekly-title=TEXT    Its title (empty: «The week»).
--weekly-parts=LIST    The kinds that go in it, comma separated (component/kind), in the order they come.
--weekly-hour=HH:MM    Its hour on the eve (18:00 if not said).
--agenda-file=PATH     The agenda of a week, a line for each thing, from PATH; - reads it from the standard input; an
                       empty file goes back to the events of the calendar. A line of three dashes ends the agenda and
                       the line after it is the footer of the message, after the menu (such as the article of the
                       month); with «--- whatsapp», only in the text of the channel of WhatsApp.
--weekly-image=PATH    The drawing on top of every «The week», a PNG or a JPEG, from PATH (- reads it from the
                       standard input); none takes it away.
--week-image=PATH      The drawing of one week only, which goes instead of the one of every week (one for the
                       holidays); none takes it away, and that week has the one of every week again.
--image-ai             The drawing was made or edited with artificial intelligence: whoever publishes it in the
                       channel of WhatsApp is told to give it the label WhatsApp asks for.
--week=YYYY-MM-DD      Any day of the week of --agenda-file and --week-image; the week of the next «The week» if not
                       said.
--status               Shows the kinds and their rule, and the next «The week» as it would go.
-h, --help             This help.

Examples:
\$ sudo -u www-data php local/oksigeniamarandu/cli/channel.php --agenda-file=- --status < agenda.txt
\$ sudo -u www-data php local/oksigeniamarandu/cli/channel.php --weekly-image=- --status < drawing.png
";
    exit(0);
}

$list = function (string $value): array {
    return array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
};
$text = function ($value): string {
    return $value === true ? '' : trim((string)$value);
};
// The Monday of the week said with --week, or of the next «The week».
$monday = function () use ($options, $text): string {
    if ($options['week'] !== null) {
        $day = DateTime::createFromFormat('!Y-m-d', $text($options['week']), core_date::get_server_timezone_object());
        if (!$day) {
            cli_error('Not a day (YYYY-MM-DD): ' . $options['week']);
        }
        return calendar::monday($day->getTimestamp() + 12 * HOURSECS);
    }
    $next = calendar::next_week(time());
    if (!$next) {
        cli_error('None of the next weeks has class: say the week with --week');
    }
    return $next->monday;
};
// A drawing: its bytes, or null for none.
$drawing = function (string $option) use ($options, $text): ?string {
    $path = $text($options[$option]);
    if ($path === 'none') {
        return null;
    }
    $bytes = $path === '' ? false : @file_get_contents($path === '-' ? 'php://stdin' : $path);
    if ($bytes === false || $bytes === '') {
        cli_error('Cannot read the drawing from ' . $path);
    }
    return $bytes;
};

try {
    if ($options['kinds'] !== null) {
        $policies = [];
        foreach ($list($text($options['kinds'])) as $pair) {
            [$key, $policy] = array_pad(array_map('trim', explode('=', $pair, 2)), 2, '');
            if (!isset(channel::kinds()[$key]) || !in_array($policy, channel::POLICIES, true)) {
                cli_error('Not a kind and a rule (component/kind=auto, review or off): ' . $pair);
            }
            $policies[$key] = $policy;
        }
        channel::set_policies($policies);
        foreach ($policies as $key => $policy) {
            $taken = 0;
            if (channel::policy($key) === 'off') {
                [$component, $kind] = explode('/', $key, 2);
                $taken = $DB->count_records_select(
                    channel::TABLE,
                    "component = :component AND kind = :kind AND status IN ('review', 'ready', 'part')",
                    ['component' => $component, 'kind' => $kind]
                );
                $DB->set_field_select(
                    channel::TABLE,
                    'status',
                    'cancelled',
                    "component = :component AND kind = :kind AND status IN ('review', 'ready', 'part')",
                    ['component' => $component, 'kind' => $kind]
                );
            }
            mtrace($key . ': ' . channel::policy($key) . ($taken ? ', ' . $taken . ' waiting taken back' : ''));
        }
    }
    if ($options['weekly-title'] !== null) {
        set_config('channelweeklytitle', clean_param($text($options['weekly-title']), PARAM_TEXT), 'local_oksigeniamarandu');
    }
    if ($options['weekly-hour'] !== null) {
        $hour = $text($options['weekly-hour']);
        if ($hour !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hour)) {
            cli_error('Not an hour (HH:MM): ' . $hour);
        }
        set_config('weeklyhour', $hour, 'local_oksigeniamarandu');
    }
    if ($options['weekly-parts'] !== null) {
        $wanted = $list($text($options['weekly-parts']));
        $kept = weekly::set_parts($wanted);
        if (count($kept) !== count($wanted)) {
            mtrace('Not declared, left out: ' . implode(', ', array_diff($wanted, $kept)));
        }
        mtrace('In «The week»: ' . ($kept ? implode(', ', $kept) : 'only the agenda'));
    }
    if ($options['weekly'] !== null) {
        weekly::set_on(!empty($options['weekly']));
        mtrace('«The week»: ' . (weekly::is_on() ? 'on' : 'off'));
    }
    if ($options['agenda-file'] !== null) {
        $file = $text($options['agenda-file']) === '-' ? 'php://stdin' : $text($options['agenda-file']);
        $agenda = @file_get_contents($file);
        if ($agenda === false) {
            cli_error('Cannot read the agenda from ' . $options['agenda-file']);
        }
        $week = $monday();
        $lines = weekly::set_agenda($week, $agenda);
        mtrace('Agenda of the week of ' . $week . ': ' . ($lines ? count($lines) . ' lines' : 'the calendar'));
        $footer = weekly::footer($week);
        mtrace('Footer: ' . ($footer === null ? 'none' : $footer['text'] . ($footer['whatsapp'] ? ' (only WhatsApp)' : '')));
    }
    if ($options['weekly-image'] !== null) {
        $name = weekly::set_image($drawing('weekly-image'), '', !empty($options['image-ai']));
        mtrace('Drawing of every week: ' . ($name ?? 'none'));
    }
    if ($options['week-image'] !== null) {
        $week = $monday();
        $name = weekly::set_image($drawing('week-image'), $week, !empty($options['image-ai']));
        mtrace('Drawing of the week of ' . $week . ': ' . ($name ?? 'none, the one of every week'));
    }
    if (!$nothing) {
        $counts = weekly::prepare();
        if (array_sum($counts)) {
            mtrace('Prepared: ' . json_encode($counts));
        }
    }
    if ($options['status']) {
        foreach (channel::kinds() as $key => $kind) {
            mtrace($key . ': ' . channel::policy($key) . (weekly::holds($key, false) ? ', in «The week»' : ''));
        }
        mtrace('«The week»: ' . (weekly::is_on() ? 'on' : 'off') . ', «' . weekly::title() . '»');
        $next = weekly::next();
        if (!$next) {
            mtrace('None of the next weeks has class.');
        } else {
            mtrace('Next: week of ' . $next->monday . ', first day with class ' . $next->first . ', goes '
                . userdate($next->at, '%A %d %B %Y, %H:%M') . '; agenda ' . ($next->agenda ? 'written' : 'of the calendar') . '.');
            $image = weekly::image($next->monday);
            mtrace('Drawing: ' . ($image === null ? 'none' : $image['name'] . ($image['own'] ? ', of this week' : ', of every week')
                . ($image['ai'] ? ', made with AI' : '') . ', on top: ' . $image['url']));
            mtrace($next->content === null ? 'Nothing to say.' : watext::post(channel::clean($next->content)));
        }
    }
} catch (\moodle_exception $e) {
    cli_error($e->getMessage());
}
exit(0);
