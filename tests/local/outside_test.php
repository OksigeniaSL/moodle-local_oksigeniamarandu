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
 * The menu of an area outside the platform on Telegram: the presses and what is written after them in the tray, the
 * answers in their chat alone, the «no» to an area alone and the menu of commands of each chat. With example data.
 *
 * @package    local_oksigeniamarandu
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\outside
 */
#[\PHPUnit\Framework\Attributes\CoversClass(outside::class)]
final class outside_test extends \advanced_testcase {
    /** A Wednesday at 11:00 in Madrid, out of the quiet hours. */
    private const WEDNESDAY = 1793181600;

    /** A photo of one point, a PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** The menu of the example: the cards of the doors. */
    private const MENU = [
        'command' => 'llaves',
        'title' => 'Llaves',
        'text' => "Tu tarjeta\n¿Qué necesitas?",
        'prefix' => 'oke:',
        'buttons' => [
            [['text' => 'Mi tarjeta', 'data' => 'oke:mitarjeta'], ['text' => 'Mi correo', 'data' => 'oke:correo']],
            [['text' => 'No abre', 'data' => 'oke:noabre']],
        ],
        'wait' => 'Un momento…',
        'textafter' => ['oke:correo'],
    ];

    /**
     * Madrid time and the quiet hours of the wizard.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid');
        set_config('quietfrom', '20:00', 'local_oksigeniamarandu');
        set_config('quietto', '08:00', 'local_oksigeniamarandu');
        set_config('quietdays', '6,0', 'local_oksigeniamarandu');
    }

    /**
     * A bot that keeps what it would send, and can refuse to change messages.
     *
     * @param bool $refuseedits Whether editMessageText fails, as with a message too old.
     * @return telegram_api
     */
    private function bot(bool $refuseedits = false): telegram_api {
        return new class ('123456789:fake', $refuseedits) extends telegram_api {
            /** @var array Each call: method and parameters. */
            public $calls = [];
            /** @var bool Whether it refuses to change messages. */
            private $refuse;

            /**
             * The bot.
             *
             * @param string $token The token.
             * @param bool $refuse Whether it refuses to change messages.
             */
            public function __construct(string $token, bool $refuse) {
                parent::__construct($token);
                $this->refuse = $refuse;
            }

            /**
             * Keeps what would go to Telegram.
             *
             * @param string $method The method.
             * @param string $body Its parameters.
             * @return string
             */
            protected function request(string $method, string $body): string {
                $this->calls[] = [$method, json_decode($body, true)];
                if ($this->refuse && $method === 'editMessageText') {
                    return '{"ok":false,"error_code":400,"description":"Bad Request: message can\'t be edited"}';
                }
                return '{"ok":true,"result":{"message_id":' . (200 + count($this->calls)) . '}}';
            }

            /**
             * Keeps what would go up to Telegram with a file, and answers with the id of a photo.
             *
             * @param string $method The method.
             * @param array $fields Its parameters, each as text.
             * @param string $name The name of the file.
             * @param string $bytes The file.
             * @return string
             */
            protected function request_file(string $method, array $fields, string $name, string $bytes): string {
                $this->calls[] = [$method, $fields];
                return '{"ok":true,"result":{"message_id":300,"photo":[{"file_id":"pequena"},{"file_id":"FOTO1"}]}}';
            }
        };
    }

    /**
     * A chat joins a card with its code.
     *
     * @param string $chat The chat of Telegram.
     * @param int $item The card.
     * @return int The chat, as Marandu numbers it.
     */
    private function join(string $chat, int $item): int {
        global $DB;
        consent::optin_from_message('tg:' . $chat, api::invite('local_oksigeniamarandu', $item, null, 'llaves'), 'join');
        return (int)$DB->get_field(consent::CONTACTS, 'id', ['phone' => 'tg:' . $chat]);
    }

    /**
     * A chat presses a button.
     *
     * @param string $chat The chat.
     * @param string $data Its data.
     * @param string $id The id of the press.
     * @return array|null What the webhook answers.
     */
    private function press(string $chat, string $data, string $id): ?array {
        return telegram::handle(['callback_query' => ['id' => $id, 'data' => $data,
            'message' => ['message_id' => 50, 'chat' => ['id' => (int)$chat, 'type' => 'private']]]]);
    }

    /**
     * A chat writes something.
     *
     * @param string $chat The chat.
     * @param string $text What it writes.
     * @param int $id The id of the message.
     * @return array|null What the webhook answers.
     */
    private function write(string $chat, string $text, int $id): ?array {
        return telegram::handle(['message' => ['message_id' => $id, 'chat' => ['id' => (int)$chat, 'type' => 'private'],
            'from' => ['id' => (int)$chat, 'first_name' => 'Rubén'], 'text' => $text]]);
    }

    /**
     * A menu says what is not right in it; a good one is kept as Telegram takes its buttons.
     */
    public function test_menu(): void {
        // A command the bot already has, in the language of the site.
        $taken = telegram_menu::list('en')[0]['command'];
        foreach (
            [['command' => 'Llaves Ya'], ['prefix' => 'a:'], ['prefix' => 'mrdx:'], ['command' => $taken],
                ['buttons' => [[['text' => 'Mal', 'data' => 'otro:x']]]], ['textafter' => ['otro:x']]] as $wrong
        ) {
            try {
                outside::set_menu('llaves', $wrong + self::MENU);
                $this->fail('Kept a wrong menu: ' . json_encode($wrong));
            } catch (\invalid_parameter_exception $e) {
                $this->assertNull(outside::menu('llaves'));
            }
        }
        $kept = outside::set_menu('llaves', self::MENU);
        $this->assertSame(['text' => 'Mi tarjeta', 'callback_data' => 'oke:mitarjeta'], $kept['buttons'][0][0]);
        $this->assertSame(['llaves' => $kept], outside::menus());
        $this->expectException(\invalid_parameter_exception::class);
        outside::set_menu('taquillas', ['prefix' => 'tq:'] + self::MENU);
    }

    /**
     * Joining by a code of an area with its own welcome reads that welcome, not the one of the site, which speaks of every
     * notice; an area without one, or a code of another kind, keeps the one of the site.
     */
    public function test_welcome(): void {
        set_config('confirmcards', 0, 'local_oksigeniamarandu');
        outside::set_menu('llaves', self::MENU);
        $code = api::invite('local_oksigeniamarandu', 109, null, 'llaves');
        $this->assertNull(outside::welcome($code));
        $plain = $this->write('7001', '/start ' . $code, 1);
        $this->assertStringNotContainsString('tarjeta', $plain['text']);

        $welcome = 'Desde aquí te llegarán los avisos de tu tarjeta: cuándo deja de abrir y lo que pidas. Nada más.';
        outside::set_menu('llaves', ['welcome' => $welcome] + self::MENU);
        $code = api::invite('local_oksigeniamarandu', 110, null, 'llaves');
        $this->assertSame($welcome, outside::welcome($code));
        $answer = $this->write('7002', '/start ' . $code, 2);
        $this->assertSame(['method' => 'sendMessage', 'chat_id' => '7002', 'text' => $welcome], $answer);
        $this->assertNull(outside::welcome(api::invite('core', 0, 2)));
        $this->expectException(\invalid_parameter_exception::class);
        outside::set_menu('llaves', ['welcome' => str_repeat('a', 1001)] + self::MENU);
    }

    /**
     * The command, or the word, opens the menu for a chat joined to the area, and only for it; what it writes that nobody
     * takes gets the menu too.
     */
    public function test_opens(): void {
        outside::set_menu('llaves', self::MENU);
        $this->join('555', 109);
        consent::optin_from_message('tg:556', api::invite('local_oksigeniamarandu', 7), 'join');
        $menu = $this->write('555', '/llaves', 1);
        $this->assertSame('sendMessage', $menu['method']);
        $this->assertSame('oke:noabre', $menu['reply_markup']['inline_keyboard'][1][0]['callback_data']);
        $this->assertSame([['type' => 'bold', 'offset' => 0, 'length' => 10]], $menu['entities']);
        $this->assertSame($menu, $this->write('555', 'Llaves', 2));
        $this->assertSame($menu, $this->write('555', 'hola', 3));
        // Not joined to the area: the help of the bot, and «this chat only sends notices».
        $this->assertArrayNotHasKey('reply_markup', $this->write('556', '/llaves', 4) ?? []);
        $this->assertArrayNotHasKey('reply_markup', $this->write('556', 'hola', 5) ?? []);
    }

    /**
     * A press goes to the tray once, with the note of the menu; the text after a button that asks for it too, once; the
     * tray gives each thing once.
     */
    public function test_tray(): void {
        global $DB;
        outside::set_menu('llaves', self::MENU);
        $chat = $this->join('555', 109);
        $this->join('557', 3);
        $answer = $this->press('555', 'oke:mitarjeta', 'q1');
        $this->assertSame(['method' => 'answerCallbackQuery', 'callback_query_id' => 'q1', 'text' => 'Un momento…'], $answer);
        $this->press('555', 'oke:mitarjeta', 'q1');
        $this->assertSame(1, $DB->count_records(outside::TABLE));
        // Not joined: the button only stops waiting.
        $stop = ['method' => 'answerCallbackQuery', 'callback_query_id' => 'q9'];
        $this->assertSame($stop, $this->press('558', 'oke:noabre', 'q9'));
        // A button of no menu is not for it.
        $this->assertNull(outside::callback(['id' => 'q8', 'data' => 'otro:x', 'message' => ['chat' => ['id' => 555,
            'type' => 'private']]]));
        // What is written after «Mi correo» goes with it; what comes after that, no longer.
        $this->press('555', 'oke:correo', 'q2');
        $this->assertSame('Un momento…', $this->write('555', 'ruben@ejemplo.org', 10)['text']);
        $this->write('555', 'ruben@ejemplo.org', 10);
        $this->assertSame('sendMessage', $this->write('555', 'gracias', 11)['method']);
        $tray = outside::inbox('llaves', self::WEDNESDAY);
        $this->assertCount(3, $tray);
        $this->assertSame(
            ['item' => 109, 'chat' => $chat, 'action' => 'oke:correo', 'text' => 'ruben@ejemplo.org'],
            array_intersect_key($tray[2], array_flip(['item', 'chat', 'action', 'text']))
        );
        $this->assertSame([], outside::inbox('llaves'));
        // A chat joined to two cards: the newest, and both.
        $this->join('555', 110);
        $this->press('555', 'oke:noabre', 'q3');
        $this->assertSame([110, 109], outside::inbox('llaves')[0]['items']);
        // After the quarter of an hour, the text is not for the tray.
        $this->press('555', 'oke:correo', 'q4');
        $DB->set_field(outside::TABLE, 'timecreated', time() - outside::TEXTWAIT - 1, ['ref' => 'tgq.q4']);
        $this->write('555', 'tarde@ejemplo.org', 12);
        $this->assertSame([''], array_column(outside::inbox('llaves'), 'text'));
    }

    /**
     * The answer changes the message of the button, or goes as a new one if it cannot; in its chat alone; inside the hour
     * also in the quiet hours, later only urgent.
     */
    public function test_reply(): void {
        global $DB;
        outside::set_menu('llaves', self::MENU);
        $this->join('555', 109);
        $this->press('555', 'oke:mitarjeta', 'q1');
        $id = (int)$DB->get_field(outside::TABLE, 'id', ['ref' => 'tgq.q1']);
        $bot = $this->bot();
        $buttons = [[['text' => 'Gracias', 'data' => 'oke:gracias']]];
        $this->assertSame(['sent' => true, 'edited' => true], outside::reply($id, "Activa\nHasta junio.", $buttons, false, $bot));
        [$method, $params] = $bot->calls[0];
        $this->assertSame(['editMessageText', '555', 50], [$method, $params['chat_id'], $params['message_id']]);
        $this->assertSame('oke:gracias', $params['reply_markup']['inline_keyboard'][0][0]['callback_data']);
        // With several lines the first goes in bold, as in the notices: nothing to escape.
        $this->assertSame([['type' => 'bold', 'offset' => 0, 'length' => 6]], $params['entities']);
        // A message too old to change: a new one.
        $bot = $this->bot(true);
        $this->assertSame(['sent' => true, 'edited' => false], outside::reply($id, 'Otra vez', null, false, $bot));
        $this->assertSame(['editMessageText', 'sendMessage'], array_column($bot->calls, 0));
        // Buttons of another menu, no.
        try {
            outside::reply($id, 'Mal', [[['text' => 'Mal', 'data' => 'otro:x']]], false, $this->bot());
            $this->fail('Answered with buttons of another menu.');
        } catch (\invalid_parameter_exception $e) {
            $this->assertStringContainsString('oke:', $e->debuginfo);
        }
        // A press of the morning answered at 21:00: it waits for 8:00, unless urgent.
        $DB->set_field(outside::TABLE, 'timecreated', self::WEDNESDAY, ['id' => $id]);
        $night = self::WEDNESDAY + 10 * HOURSECS;
        $waits = outside::reply($id, 'Ya', null, false, $this->bot(), $night);
        $this->assertSame(['waiting' => self::WEDNESDAY + 21 * HOURSECS], $waits);
        $this->assertTrue(outside::reply($id, 'Ya', null, true, $this->bot(), $night)['sent']);
        // Pressed at 20:30, answered at 21:00: the person is waiting.
        $DB->set_field(outside::TABLE, 'timecreated', $night - 30 * MINSECS, ['id' => $id]);
        $this->assertTrue(outside::reply($id, 'Ya', null, false, $this->bot(), $night)['sent']);
        // Whoever left the area gets nothing.
        api::unlink('local_oksigeniamarandu', 109, null, 'llaves');
        $this->assertSame(['sent' => false, 'gone' => true], outside::reply($id, 'Ya', null, true, $this->bot()));
        $this->assertArrayHasKey('error', outside::reply($id + 1000, 'Ya', null, true, $this->bot()));
    }

    /**
     * The menu as a photo: it goes up once, and then by its id in the answer to the webhook; its answers change the text
     * below it, while they fit; a menu without photo takes it away.
     */
    public function test_photo(): void {
        global $DB;
        foreach ([['photo_b64' => base64_encode('hola')], ['photo_b64' => self::PNG, 'text' => str_repeat('a', 1025)]] as $wrong) {
            try {
                outside::set_menu('llaves', $wrong + self::MENU);
                $this->fail('Kept a wrong photo: ' . array_key_last($wrong));
            } catch (\invalid_parameter_exception $e) {
                $this->assertNull(outside::menu('llaves'));
            }
        }
        $this->assertSame('llaves.png', outside::set_menu('llaves', ['photo_b64' => self::PNG] + self::MENU)['photo']);
        $this->join('555', 109);
        $bot = $this->bot();
        $this->assertFalse(outside::command('tg:555', 'llaves', $bot));
        [$method, $fields] = $bot->calls[0];
        $this->assertSame('sendPhoto', $method);
        $this->assertSame([['type' => 'bold', 'offset' => 0, 'length' => 10]], json_decode($fields['caption_entities'], true));
        $menu = outside::command('tg:555', 'llaves', $bot);
        $this->assertSame(['sendPhoto', 'FOTO1'], [$menu['method'], $menu['photo']]);
        $this->assertSame('oke:noabre', $menu['reply_markup']['inline_keyboard'][1][0]['callback_data']);
        // Without the bot, as text.
        $this->assertSame('sendMessage', outside::command('tg:555', 'llaves')['method']);
        // The answer to a press of the photo changes its text below; one too long goes as a new message.
        telegram::handle(['callback_query' => ['id' => 'q1', 'data' => 'oke:mitarjeta', 'message' => ['message_id' => 60,
            'photo' => [['file_id' => 'FOTO1']], 'chat' => ['id' => 555, 'type' => 'private']]]]);
        $id = (int)$DB->get_field(outside::TABLE, 'id', ['ref' => 'tgq.q1']);
        $bot = $this->bot();
        $this->assertTrue(outside::reply($id, "Activa\nHasta junio.", null, false, $bot)['edited']);
        [$method, $params] = $bot->calls[0];
        $this->assertSame(['editMessageCaption', 60], [$method, $params['message_id']]);
        $this->assertSame([['type' => 'bold', 'offset' => 0, 'length' => 6]], $params['caption_entities']);
        $bot = $this->bot();
        $this->assertFalse(outside::reply($id, str_repeat('b', 1100), null, false, $bot)['edited']);
        $this->assertSame(['sendMessage'], array_column($bot->calls, 0));
        // The next answer changes that new message, a text.
        $bot = $this->bot();
        outside::reply($id, 'Otra', null, false, $bot);
        $this->assertSame('editMessageText', $bot->calls[0][0]);
        // A menu without photo: the photo goes.
        $this->assertSame('', outside::set_menu('llaves', self::MENU)['photo']);
        $this->assertEmpty(get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_oksigeniamarandu',
            'outsidemenu',
            0,
            'id',
            false
        ));
    }

    /**
     * A «no» to the notices of the area for a card, alone, with its trail; the code of the card again takes it back.
     */
    public function test_optout(): void {
        global $DB;
        notices::set('local_oksigeniamarandu/outside', 'telegram', true);
        $chat = $this->join('555', 109);
        consent::optin_from_message('tg:555', api::invite('local_oksigeniamarandu', 7), 'join');
        $this->assertArrayHasKey('error', outside::set_optout('llaves', 110, $chat, true));
        $this->assertSame(['changed' => true, 'out' => true], outside::set_optout('llaves', 109, $chat, true));
        $this->assertSame(['changed' => false, 'out' => true], outside::set_optout('llaves', 109, $chat, true));
        $contact = $DB->get_record(consent::CONTACTS, ['id' => $chat]);
        $this->assertTrue(consent::out_of($contact, 'local_oksigeniamarandu', 'llaves'));
        $this->assertFalse(consent::out_of($contact, 'local_oksigeniamarandu'));
        $trail = ['contactid' => $chat, 'detail' => 'scope:local_oksigeniamarandu/llaves'];
        $this->assertTrue($DB->record_exists(consent::LOG, $trail));
        // The notice of the card is not sent to it; the rest goes.
        api::outside('llaves', 109, 'Tu tarjeta caduca el viernes.');
        queue::process(null, self::WEDNESDAY, $this->bot());
        $this->assertSame('notactive', $DB->get_field(queue::TABLE, 'error', ['notice' => 'outside']));
        $this->assertSame(['changed' => true, 'out' => false], outside::set_optout('llaves', 109, $chat, false));
        outside::set_optout('llaves', 109, $chat, true);
        consent::optin_from_message('tg:555', api::invite('local_oksigeniamarandu', 109, null, 'llaves'), 'join');
        $contact = $DB->get_record(consent::CONTACTS, ['id' => $chat]);
        $this->assertFalse(consent::out_of($contact, 'local_oksigeniamarandu', 'llaves'));
    }

    /**
     * Each chat joined to the area gets the commands of the bot and that of the menu in the menu of its own chat, once;
     * whoever leaves gets the menu of every chat back.
     */
    public function test_commands(): void {
        outside::set_menu('llaves', self::MENU);
        $this->join('555', 109);
        $this->join('557', 3);
        $bot = $this->bot();
        $this->assertSame(['set' => 2, 'removed' => 0], outside::sync_commands($bot));
        [$method, $params] = $bot->calls[0];
        $this->assertSame(['setMyCommands', 'chat'], [$method, $params['scope']['type']]);
        $this->assertSame(['command' => 'llaves', 'description' => 'Llaves'], end($params['commands']));
        $this->assertSame(['set' => 0, 'removed' => 0], outside::sync_commands($this->bot()));
        api::unlink('local_oksigeniamarandu', 3, null, 'llaves');
        $bot = $this->bot();
        $this->assertSame(['set' => 0, 'removed' => 1], outside::sync_commands($bot));
        $this->assertSame(['deleteMyCommands', '557'], [$bot->calls[0][0], $bot->calls[0][1]['scope']['chat_id']]);
    }
}
