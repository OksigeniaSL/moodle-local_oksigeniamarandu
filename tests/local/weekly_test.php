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

use local_oksigeniamarandu\api;

/**
 * Tests of «The week» of the channel: one message on the eve of the first day with class, with the agenda and the posts
 * that go in it, which do not go by themselves.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\weekly
 */
final class weekly_test extends \advanced_testcase {
    /**
     * A site with its bot, its channel and a calendar, Madrid time, a made-up plugin with a menu of the week, and «The
     * week» on, with that menu in it.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid');
        set_config('telegramtoken', \core\encryption::encrypt('123456789:' . str_repeat('A', 35)), 'local_oksigeniamarandu');
        set_config('telegrambot', 'example_school_bot', 'local_oksigeniamarandu');
        set_config('telegrambotid', '123456789', 'local_oksigeniamarandu');
        set_config('channelid', '-1001234567890', 'local_oksigeniamarandu');
        set_config('channeltitle', 'Escuela Ejemplo', 'local_oksigeniamarandu');
        set_config('calendarkeywords', 'No lectivo, Semana Santa', 'local_oksigeniamarandu');
        foreach (['postgap', 'postperday', 'postperweek'] as $name) {
            set_config($name, 0, 'local_oksigeniamarandu');
        }
        channel::declare_for_tests(['local_example' => [
            'week_menu' => ['review' => false],
            'open_day' => ['review' => false],
        ]]);
        calendar::fake_for_tests($this->ical());
        weekly::set_parts(['local_example/week_menu']);
        weekly::set_on(true);
        set_config('channelweeklytitle', 'La semana en la Escuela Ejemplo', 'local_oksigeniamarandu');
    }

    /**
     * The tests forget their kinds and their calendar.
     */
    protected function tearDown(): void {
        channel::declare_for_tests([]);
        calendar::fake_for_tests(null);
        parent::tearDown();
    }

    /**
     * A made-up calendar: Monday 2 November without class, two events that week (one on Monday), and the week of 9
     * November without class.
     *
     * @return string
     */
    private function ical(): string {
        $events = [
            ['UID:1', 'DTSTART;VALUE=DATE:20261102', 'DTEND;VALUE=DATE:20261103', 'SUMMARY:No lectivo'],
            ['UID:2', 'DTSTART;TZID=Europe/Madrid:20261102T100000', 'DTEND;TZID=Europe/Madrid:20261102T110000',
                'SUMMARY:Claustro'],
            ['UID:3', 'DTSTART;TZID=Europe/Madrid:20261104T170000', 'DTEND;TZID=Europe/Madrid:20261104T183000',
                'SUMMARY:Reunión de familias'],
            ['UID:4', 'DTSTART;VALUE=DATE:20261109', 'DTEND;VALUE=DATE:20261114', 'SUMMARY:Semana Santa'],
            ['UID:5', 'DTSTART;TZID=Europe/Madrid:20261118T090000', 'DTEND;TZID=Europe/Madrid:20261118T100000',
                'SUMMARY:Feria del libro'],
        ];
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Example//Calendar//ES', 'X-WR-TIMEZONE:Europe/Madrid'];
        foreach ($events as $event) {
            $lines = array_merge($lines, ['BEGIN:VEVENT', 'DTSTAMP:20261001T000000Z'], $event, ['END:VEVENT']);
        }
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * A time of 2026, in Madrid.
     *
     * @param string $when As 2026-11-02 08:00.
     * @return int
     */
    private function time_of(string $when): int {
        return (new \DateTime($when, new \DateTimeZone('Europe/Madrid')))->getTimestamp();
    }

    /**
     * A bot that keeps what it is asked and answers as Telegram.
     *
     * @return telegram_api
     */
    private function bot(): telegram_api {
        return new class ('123456789:fake') extends telegram_api {
            /** @var array The methods called, with their parameters. */
            public $calls = [];

            /**
             * Keeps it and answers.
             *
             * @param string $method The method.
             * @param string $body Its parameters.
             * @return string
             */
            protected function request(string $method, string $body): string {
                $this->calls[] = [$method, json_decode($body, true)];
                if ($method === 'getChatMemberCount') {
                    return '{"ok":true,"result":1}';
                }
                return json_encode(['ok' => true, 'result' => ['message_id' => 40 + count($this->calls)]]);
            }
        };
    }

    /**
     * The menu of the week of 2 November, as the plugin posts it: on Sunday at 18:00.
     *
     * @param int $now The time.
     * @param array $lines Its lines.
     * @return int The post.
     */
    private function menu(int $now, array $lines = ['Mar 3: Lentejas', 'Mié 4: Potaje']): int {
        return channel::post(
            'local_example',
            'week_menu',
            ['title' => 'El menú de la semana', 'lines' => $lines,
            'url' => 'https://example.org/menu', 'label' => 'Ver el menú'],
            $this->time_of('2026-11-01 18:00'),
            false,
            'menu-20261102',
            null,
            $now
        );
    }

    /**
     * A week whose Monday has no class: «The week» goes on Monday at 18:00, with the events from Tuesday and the menu, and
     * the menu does not go by itself; once out, the menu is in it.
     */
    public function test_eve_of_the_first_day_with_class(): void {
        global $DB;
        $id = $this->menu($this->time_of('2026-10-30 10:00'));
        $this->assertSame('part', $DB->get_field(channel::TABLE, 'status', ['id' => $id]));
        $this->assertSame('ready', api::channel_state('local_example', 'week_menu', 'menu-20261102')['status']);

        // Three days before, not yet.
        $this->assertSame(0, weekly::prepare($this->time_of('2026-10-30 10:00'))['weekly']);
        $this->assertSame(1, weekly::prepare($this->time_of('2026-10-31 09:00'))['weekly']);
        $post = $DB->get_record(channel::TABLE, ['kind' => weekly::KIND]);
        $this->assertSame('weekly-20261102', $post->sourcekey);
        $this->assertSame('ready', $post->status);
        $this->assertSame($this->time_of('2026-11-02 18:00'), (int)$post->timeplanned);
        $content = json_decode($post->content, true);
        $this->assertSame('La semana en la Escuela Ejemplo', $content['title']);
        $this->assertCount(2, $content['sections']);
        $this->assertSame(get_string('channel:cal:weektitle', 'local_oksigeniamarandu'), $content['sections'][0]['title']);
        $agenda = implode("\n", $content['sections'][0]['lines']);
        $this->assertStringContainsString('Reunión de familias', $agenda);
        $this->assertStringNotContainsString('Claustro', $agenda);
        $this->assertSame(
            ['title' => 'El menú de la semana', 'lines' => ['Mar 3: Lentejas', 'Mié 4: Potaje']],
            $content['sections'][1]
        );
        $this->assertSame('https://example.org/menu', $content['url']);
        $this->assertSame(
            ['status' => 'ready', 'time' => $this->time_of('2026-11-02 18:00'), 'expires' => null],
            api::channel_state('local_example', 'week_menu', 'menu-20261102')
        );

        // The menu changes while it waits: «The week» follows it.
        $this->menu($this->time_of('2026-11-01 10:00'), ['Mar 3: Lentejas', 'Mié 4: Garbanzas']);
        $this->assertSame('part', $DB->get_field(channel::TABLE, 'status', ['id' => $id]));
        weekly::prepare($this->time_of('2026-11-01 11:00'));
        $content = json_decode($DB->get_field(channel::TABLE, 'content', ['kind' => weekly::KIND]), true);
        $this->assertSame(['Mar 3: Lentejas', 'Mié 4: Garbanzas'], $content['sections'][1]['lines']);

        // On Sunday at 18:00 nothing goes; on Monday at 18:00, «The week», in one message with its headings.
        $bot = $this->bot();
        $this->assertSame(0, channel::process($bot, $this->time_of('2026-11-01 18:05'))['published']);
        $this->assertSame(1, channel::process($bot, $this->time_of('2026-11-02 18:00'))['published']);
        $sent = array_values(array_filter($bot->calls, function ($call) {
            return $call[0] === 'sendRichMessage';
        }));
        $this->assertCount(1, $sent);
        $headings = array_column(array_filter($sent[0][1]['rich_message']['blocks'], function ($block) {
            return $block['type'] === 'heading';
        }), 'text');
        $this->assertSame(['La semana en la Escuela Ejemplo', get_string('channel:cal:weektitle', 'local_oksigeniamarandu'),
            'El menú de la semana'], array_values($headings));
        $this->assertSame('merged', $DB->get_field(channel::TABLE, 'status', ['id' => $id]));
        $state = api::channel_state('local_example', 'week_menu', 'menu-20261102');
        $this->assertSame(['published', $this->time_of('2026-11-02 18:00')], [$state['status'], $state['time']]);

        // The menu again, once «The week» is out: it does not come back.
        $this->assertSame(0, $this->menu($this->time_of('2026-11-02 19:00')));
    }

    /**
     * The agenda a person writes goes instead of the calendar, without its heading or the marks of a list; empty, the
     * calendar again.
     */
    public function test_written_agenda(): void {
        global $DB;
        $this->menu($this->time_of('2026-10-31 09:00'));
        $heading = get_string('channel:cal:weektitle', 'local_oksigeniamarandu');
        $lines = weekly::set_agenda('2026-11-02', $heading . ":\n• Miércoles 4: reunión de familias, 17:00\n\n- Viernes 6: "
            . "festival de otoño", $this->time_of('2026-10-31 09:00'));
        $this->assertSame(['Miércoles 4: reunión de familias, 17:00', 'Viernes 6: festival de otoño'], $lines);
        weekly::prepare($this->time_of('2026-10-31 09:00'));
        $content = json_decode($DB->get_field(channel::TABLE, 'content', ['kind' => weekly::KIND]), true);
        $this->assertSame($lines, $content['sections'][0]['lines']);

        weekly::set_agenda('2026-11-02', '', $this->time_of('2026-10-31 10:00'));
        weekly::prepare($this->time_of('2026-10-31 10:00'));
        $content = json_decode($DB->get_field(channel::TABLE, 'content', ['kind' => weekly::KIND]), true);
        $this->assertStringContainsString('Reunión de familias', implode("\n", $content['sections'][0]['lines']));
    }

    /**
     * A line of three dashes ends the agenda and the line after it is the footer, the last line of the message after the
     * menu, in Telegram and in WhatsApp; «--- whatsapp», only in WhatsApp; without the line, no footer.
     */
    public function test_footer(): void {
        global $DB;
        $this->menu($this->time_of('2026-10-31 09:00'));
        $article = 'Artículo del mes: Dormir bien https://example.org/sueno';
        $lines = weekly::set_agenda(
            '2026-11-02',
            "Miércoles 4: reunión de familias\n---\n\n" . $article . "\nNo cabe",
            $this->time_of('2026-10-31 09:00')
        );
        $this->assertSame(['Miércoles 4: reunión de familias'], $lines);
        $this->assertSame(['text' => $article, 'whatsapp' => false], weekly::footer('2026-11-02'));
        weekly::prepare($this->time_of('2026-10-31 09:00'));
        $post = $DB->get_record(channel::TABLE, ['kind' => weekly::KIND]);
        $content = json_decode($post->content, true);
        $this->assertSame($article, $content['footer']);
        $this->assertArrayNotHasKey('wafooter', $content);

        // In Telegram, the last paragraph, before the button of the menu.
        $bot = $this->bot();
        $this->assertSame(1, channel::process($bot, $this->time_of('2026-11-02 18:00'))['published']);
        $sent = array_values(array_filter($bot->calls, function ($call) {
            return $call[0] === 'sendRichMessage';
        }));
        $blocks = $sent[0][1]['rich_message']['blocks'];
        $this->assertSame(['type' => 'paragraph', 'text' => $article], $blocks[count($blocks) - 2]);
        $this->assertSame('buttons', $blocks[count($blocks) - 1]['type']);

        // In WhatsApp, after the link of the menu.
        $text = watext::post($content, 'https://example.org/m', 'Ver el menú');
        $this->assertStringEndsWith("Ver el menú: https://example.org/m\n\n" . $article, $text);

        // Only for WhatsApp.
        weekly::set_agenda(
            '2026-11-16',
            "Miércoles 18: feria del libro\n--- WhatsApp\n" . $article,
            $this->time_of('2026-11-12 09:00')
        );
        $this->assertSame(['text' => $article, 'whatsapp' => true], weekly::footer('2026-11-16'));
        weekly::prepare($this->time_of('2026-11-13 09:00'));
        $content = json_decode($DB->get_field(channel::TABLE, 'content', ['kind' => weekly::KIND,
            'sourcekey' => 'weekly-20261116']), true);
        $this->assertArrayNotHasKey('footer', $content);
        $this->assertSame($article, $content['wafooter']);
        $rich = rich::blocks(channel::clean($content), null, null, '');
        $this->assertStringNotContainsString('sueno', json_encode($rich));
        $this->assertStringEndsWith("\n\n" . $article, watext::post(channel::clean($content)));

        // The agenda again, without the line: no footer.
        weekly::set_agenda('2026-11-16', 'Miércoles 18: feria del libro', $this->time_of('2026-11-13 10:00'));
        $this->assertNull(weekly::footer('2026-11-16'));
        weekly::prepare($this->time_of('2026-11-13 10:00'));
        $content = json_decode($DB->get_field(channel::TABLE, 'content', ['kind' => weekly::KIND,
            'sourcekey' => 'weekly-20261116']), true);
        $this->assertArrayNotHasKey('wafooter', $content);
    }

    /**
     * The drawing on top: the one of every week, or the one of a week, which goes instead; in Telegram, above the title.
     * One that Telegram would not take changes nothing, and the drawings of the weeks that are over go.
     */
    public function test_drawing(): void {
        global $DB;
        $now = $this->time_of('2026-10-31 09:00');
        $this->menu($now);
        $this->assertNull(weekly::image('2026-11-02'));
        $every = $this->png(800, 400, 1);
        $name = weekly::set_image($every, '', false, $now);
        $this->assertMatchesRegularExpression('/^drawing-[0-9a-f]{8}\.png$/', $name);
        weekly::prepare($now);
        $content = json_decode($DB->get_field(channel::TABLE, 'content', ['kind' => weekly::KIND]), true);
        $this->assertStringEndsWith('/local_oksigeniamarandu/weekly/0/' . $name, $content['image']);
        $this->assertTrue($content['imagetop']);
        $this->assertArrayNotHasKey('ai', $content);
        $this->assertSame($every, rich::image($content['image']));

        // In Telegram, the photo first, then the title.
        $blocks = rich::blocks(channel::clean($content), 'attach://image', null, '');
        $this->assertSame('photo', $blocks[0]['type']);
        $this->assertSame(['type' => 'heading', 'text' => 'La semana en la Escuela Ejemplo', 'size' => 2], $blocks[1]);
        // Without an image, it says nothing of where the image goes.
        $this->assertArrayNotHasKey('imagetop', rich::clean(['title' => 'Sin dibujo', 'imagetop' => true]));

        // The one of the week goes instead, with its label of AI; taken away, the one of every week again.
        $own = $this->png(600, 600, 2);
        $ownname = weekly::set_image($own, '2026-11-02', true, $now);
        $this->assertNotSame($name, $ownname);
        $image = weekly::image('2026-11-02');
        $this->assertSame([$ownname, true, true], [$image['name'], $image['own'], $image['ai']]);
        weekly::prepare($now);
        $content = json_decode($DB->get_field(channel::TABLE, 'content', ['kind' => weekly::KIND]), true);
        $this->assertStringContainsString('/weekly/20261102/' . $ownname, $content['image']);
        $this->assertTrue($content['ai']);
        weekly::set_image(null, '2026-11-02', false, $now);
        $image = weekly::image('2026-11-02');
        $this->assertSame([$name, false, false], [$image['name'], $image['own'], $image['ai']]);

        // Not an image that Telegram takes: nothing changes.
        foreach (['not a drawing', $this->png(2000, 40, 3)] as $bytes) {
            try {
                weekly::set_image($bytes, '', false, $now);
                $this->fail('A drawing Telegram would not take was kept');
            } catch (\invalid_parameter_exception $e) {
                $this->assertSame($name, weekly::image('2026-11-02')['name']);
            }
        }

        // The drawing of a week that is over goes when another one is set.
        weekly::set_image($own, '2026-11-02', false, $now);
        weekly::set_image($own, '2026-11-16', false, $this->time_of('2026-11-20 09:00'));
        $this->assertFalse(weekly::image('2026-11-02')['own']);
        $this->assertTrue(weekly::image('2026-11-16')['own']);

        // Without any, none.
        weekly::set_image(null, '', false, $now);
        weekly::set_image(null, '2026-11-16', false, $now);
        $this->assertNull(weekly::image('2026-11-16'));
    }

    /**
     * A PNG of one colour.
     *
     * @param int $width Its width.
     * @param int $height Its height.
     * @param int $shade Which colour, so that two are not the same.
     * @return string
     */
    private function png(int $width, int $height, int $shade): string {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 40 * $shade, 120, 200));
        ob_start();
        imagepng($image);
        $bytes = (string)ob_get_clean();
        imagedestroy($image);
        return $bytes;
    }

    /**
     * A week without class has no «The week»: the next one goes on the eve of the next week with class, and the menu of
     * the week without class expires with it.
     */
    public function test_week_without_class(): void {
        global $DB;
        $next = calendar::next_week($this->time_of('2026-11-03 09:00'));
        $this->assertSame(['2026-11-16', '2026-11-16'], [$next->monday, $next->first]);
        $this->assertSame($this->time_of('2026-11-15 18:00'), $next->at);
        $this->assertStringContainsString('Feria del libro', implode("\n", $next->lines));

        $id = channel::post(
            'local_example',
            'week_menu',
            ['title' => 'El menú de la semana', 'lines' => ['Lun 9: Sopa']],
            $this->time_of('2026-11-08 18:00'),
            false,
            'menu-20261109',
            null,
            $this->time_of('2026-11-05 09:00')
        );
        $this->assertSame('part', $DB->get_field(channel::TABLE, 'status', ['id' => $id]));
        $this->assertSame(1, weekly::prepare($this->time_of('2026-11-16 09:00'))['expired']);
        $this->assertSame('expired', $DB->get_field(channel::TABLE, 'status', ['id' => $id]));
    }

    /**
     * Off, the parts that wait go by themselves, as the site says for their kind; what is urgent or not a part never
     * waits for it; and on again, what waits to go by itself goes in it.
     */
    public function test_on_and_off(): void {
        global $DB;
        $id = $this->menu($this->time_of('2026-10-30 10:00'));
        $urgent = api::channel_post('local_example', 'week_menu', ['title' => 'Sin comedor mañana'], null, true, 'off-1');
        $other = api::channel_post('local_example', 'open_day', ['title' => 'Puertas abiertas'], null, false, 'open-1');
        $this->assertSame(['ready', 'ready'], [$DB->get_field(channel::TABLE, 'status', ['id' => $urgent]),
            $DB->get_field(channel::TABLE, 'status', ['id' => $other])]);

        weekly::set_on(false);
        $this->assertSame('ready', $DB->get_field(channel::TABLE, 'status', ['id' => $id]));
        weekly::set_on(true);
        $this->assertSame('part', $DB->get_field(channel::TABLE, 'status', ['id' => $id]));
        $this->assertSame('ready', $DB->get_field(channel::TABLE, 'status', ['id' => $other]));

        // Taken back by its plugin while it waits.
        $this->assertSame(1, api::channel_cancel('local_example', 'week_menu', 'menu-20261102'));
        $this->assertSame('cancelled', $DB->get_field(channel::TABLE, 'status', ['id' => $id]));
    }

    /**
     * With «The week», «This week» of the calendar is not prepared, and one that waited does not go.
     */
    public function test_no_this_week_of_its_own(): void {
        global $DB;
        weekly::set_on(false);
        calendar::prepare($this->time_of('2026-11-13 10:00'));
        $this->assertTrue($DB->record_exists(channel::TABLE, ['kind' => calendar::WEEK, 'status' => 'review']));
        weekly::set_on(true);
        $this->assertFalse($DB->record_exists_select(
            channel::TABLE,
            "kind = :kind AND status IN ('review', 'ready')",
            ['kind' => calendar::WEEK]
        ));
        calendar::prepare($this->time_of('2026-11-13 11:00'));
        $this->assertFalse($DB->record_exists_select(
            channel::TABLE,
            "kind = :kind AND status IN ('review', 'ready')",
            ['kind' => calendar::WEEK]
        ));
    }

    /**
     * The text for the channel of WhatsApp has each section with its heading in bold.
     */
    public function test_whatsapp_text(): void {
        $text = watext::post(channel::clean(['title' => 'La semana', 'sections' => [
            ['title' => 'Esta semana', 'lines' => ['Miércoles 4: reunión']],
            ['title' => 'El menú', 'lines' => ['Mar 3: Lentejas']],
        ]]));
        $this->assertSame("*La semana*\n\n*Esta semana*\n• Miércoles 4: reunión\n\n*El menú*\n• Mar 3: Lentejas", $text);
    }
}
