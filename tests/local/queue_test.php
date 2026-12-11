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
 * Tests of the notices: declared, their templates in Meta, and the queue with the limits of the site.
 *
 * Meta is never called: a fake keeps what would be sent. Numbers and names are made up.
 *
 * @package    local_oksigeniamarandu
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\queue
 * @covers     \local_oksigeniamarandu\local\notices
 * @covers     \local_oksigeniamarandu\local\templates
 * @covers     \local_oksigeniamarandu\api
 */
#[\PHPUnit\Framework\Attributes\CoversClass(queue::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notices::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(templates::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(api::class)]
final class queue_test extends \advanced_testcase {
    /** A Wednesday at 11:00 in Madrid, out of the quiet hours. */
    private const WEDNESDAY = 1793181600;

    /**
     * A site with its account, Spanish, Madrid time, and the general notice switched on.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->lang = 'es';
        $this->setTimezone('Europe/Madrid');
        set_config('phonenumberid', '1110000000', 'local_oksigeniamarandu');
        set_config('enablednotices', 'local_oksigeniamarandu/notification', 'local_oksigeniamarandu');
        set_config('quietfrom', '20:00', 'local_oksigeniamarandu');
        set_config('quietto', '08:00', 'local_oksigeniamarandu');
        set_config('quietdays', '6,0', 'local_oksigeniamarandu');
    }

    /**
     * A client that keeps what it would send.
     *
     * @return cloud_api
     */
    private function fake_api(): cloud_api {
        return new class ('1110000000', 'fake-token') extends cloud_api {
            /** @var array What was sent. */
            public $sent = [];

            /** @var array Templates sent for review. */
            public $created = [];

            /**
             * Keeps a template message.
             *
             * @param string $to Number.
             * @param string $template Name.
             * @param string $language Language.
             * @param array $components Values.
             * @return string
             */
            public function send_template(string $to, string $template, string $language, array $components = []): string {
                $this->sent[] = ['template', $to, $template, $language, $components];
                return 'wamid.T' . count($this->sent);
            }

            /**
             * Keeps a text message.
             *
             * @param string $to Number.
             * @param string $text Text.
             * @return string
             */
            public function send_text(string $to, string $text): string {
                $this->sent[] = ['text', $to, $text];
                return 'wamid.T' . count($this->sent);
            }

            /**
             * Keeps a template sent for review.
             *
             * @param string $wabaid Account.
             * @param array $payload Template.
             * @return array
             */
            public function create_template(string $wabaid, array $payload): array {
                $this->created[] = [$wabaid, $payload];
                return ['id' => '900' . count($this->created), 'status' => 'PENDING', 'category' => 'UTILITY'];
            }

            /**
             * What Meta says of the templates.
             *
             * @param string $wabaid Account.
             * @return array
             */
            public function list_templates(string $wabaid): array {
                return [['name' => 'mrd_local_oksigeniamarandu_notification', 'language' => 'es', 'status' => 'APPROVED',
                    'category' => 'UTILITY']];
            }
        };
    }

    /**
     * A family of a made-up plugin that joined with a code.
     *
     * @param string $phone Its number.
     * @param int $itemid Its id in the plugin.
     * @return \stdClass The contact.
     */
    private function family(string $phone, int $itemid = 42): \stdClass {
        global $DB;
        consent::optin_from_message($phone, api::invite('local_example', $itemid), 'wamid.FAKE');
        $contact = $DB->get_record(consent::CONTACTS, ['phone' => $phone], '*', MUST_EXIST);
        // Its message of joining was long ago: what goes to it now needs a template.
        $DB->set_field(consent::CONTACTS, 'lastinbound', self::WEDNESDAY - 3 * DAYSECS, ['id' => $contact->id]);
        return $contact;
    }

    /**
     * The general notice, approved by Meta.
     *
     * @return \stdClass
     */
    private function approve(): \stdClass {
        $notice = notices::get('local_oksigeniamarandu', 'notification');
        templates::submit($this->fake_api(), '2220000000', $notice, 'es');
        templates::update_from_meta('mrd_local_oksigeniamarandu_notification', 'es', 'APPROVED');
        return $notice;
    }

    /**
     * Queues the general notice for a family of the made-up plugin, as the queue holds it.
     *
     * @param int $itemid The family.
     * @param bool $urgent Whether it is urgent.
     * @return int How many numbers.
     */
    private function notify(int $itemid = 42, bool $urgent = false): int {
        global $DB;
        // A notice for a family of another plugin, queued directly: that plugin has no notices of its own here.
        $count = 0;
        $notice = notices::get('local_oksigeniamarandu', 'notification');
        foreach ($DB->get_records(consent::LINKS, ['component' => 'local_example', 'itemid' => $itemid]) as $link) {
            if ($link->contactid && $DB->get_field(consent::CONTACTS, 'status', ['id' => $link->contactid]) === 'active') {
                queue::add(
                    (int)$link->contactid,
                    $notice,
                    ['Colegio Ejemplo', 'Reunión el jueves'],
                    'https://www.example.com/moodle/x.php',
                    $urgent,
                    2 * DAYSECS,
                    self::WEDNESDAY
                );
                $count++;
            }
        }
        return $count;
    }

    /**
     * The general notice of the plugin is declared, with its texts.
     */
    public function test_declared_notices(): void {
        $notice = notices::get('local_oksigeniamarandu', 'notification');
        $this->assertNotNull($notice);
        $this->assertCount(2, $notice->examples);
        $this->assertSame('mrd_local_oksigeniamarandu_notification', notices::template_name($notice));
        $this->assertStringContainsString('{{2}}', notices::text($notice, 'template', 'es'));
        $this->assertSame('es_MX', notices::metalang('es_mx'));
        $this->assertSame('es', notices::metalang('es'));
        $this->assertSame(['local_oksigeniamarandu/notification'], notices::enabled());
    }

    /**
     * What goes to Meta: the text with its examples, utility, and the button to the link of the site.
     */
    public function test_submit_and_status_of_templates(): void {
        global $DB;
        $api = $this->fake_api();
        $notice = notices::get('local_oksigeniamarandu', 'notification');

        $template = templates::submit($api, '2220000000', $notice, 'es');

        [$wabaid, $payload] = $api->created[0];
        $this->assertSame('2220000000', $wabaid);
        $this->assertSame('UTILITY', $payload['category']);
        $this->assertSame('es', $payload['language']);
        $this->assertSame([$notice->examples], $payload['components'][0]['example']['body_text']);
        $button = $payload['components'][1]['buttons'][0];
        $this->assertStringEndsWith('/local/oksigeniamarandu/go.php?k={{1}}', $button['url']);
        $this->assertSame('pending', $template->status);
        $this->assertNull(templates::approved($notice));

        // Meta moves it to marketing, then the webhook says it is approved.
        templates::update_from_meta('mrd_local_oksigeniamarandu_notification', 'es', '', 'MARKETING');
        templates::update_from_meta('mrd_local_oksigeniamarandu_notification', 'es', 'APPROVED');
        $stored = $DB->get_record(templates::TABLE, ['id' => $template->id]);
        $this->assertSame('approved', $stored->status);
        $this->assertSame('marketing', $stored->category);
        $this->assertNotNull(templates::approved($notice));

        templates::update_from_meta('mrd_local_oksigeniamarandu_notification', 'es', 'REJECTED', '', 'INVALID_FORMAT');
        $this->assertSame('INVALID_FORMAT', $DB->get_field(templates::TABLE, 'reason', ['id' => $template->id]));
        // Another language of the same name is not this one.
        $this->assertFalse(templates::update_from_meta('mrd_local_oksigeniamarandu_notification', 'en', 'APPROVED'));

        $this->assertSame(1, templates::refresh($api, '2220000000'));
        $this->assertSame('approved', $DB->get_field(templates::TABLE, 'status', ['id' => $template->id]));
    }

    /**
     * The test message of the wizard: the sample template of Meta where the account has it; where not (a real account),
     * the general notice of the site once approved; and the hint of the test number only with one.
     */
    public function test_wizard_test_message(): void {
        $sample = new class ('1110000000', 'fake-token') extends cloud_api {
            /** @var array What was sent. */
            public $sent = [];

            /** @var bool Whether the account has the sample template. */
            public $hassample = true;

            /**
             * Keeps a template message, or refuses the sample one as a real account does.
             *
             * @param string $to Number.
             * @param string $template Name.
             * @param string $language Language.
             * @param array $components Values.
             * @return string
             */
            public function send_template(string $to, string $template, string $language, array $components = []): string {
                if ($template === 'hello_world' && !$this->hassample) {
                    throw new api_exception('error:templatenotfound', null, 132001);
                }
                $this->sent[] = [$template, $language, $components];
                return 'wamid.W' . count($this->sent);
            }
        };
        $this->assertSame('wamid.W1', test_message::send($sample, '34600000001'));
        $this->assertSame('hello_world', $sample->sent[0][0]);
        // A real account: without the general notice approved, the refusal of Meta, as it came.
        $sample->hassample = false;
        try {
            test_message::send($sample, '34600000001');
            $this->fail('No approved template to send');
        } catch (api_exception $e) {
            $this->assertSame(132001, $e->metacode);
        }
        $notice = notices::get('local_oksigeniamarandu', 'notification');
        templates::submit($this->fake_api(), '2220000000', $notice, 'es');
        templates::update_from_meta('mrd_local_oksigeniamarandu_notification', 'es', 'APPROVED');
        test_message::send($sample, '34600000001');
        [$name, $lang, $components] = end($sample->sent);
        $this->assertSame(['mrd_local_oksigeniamarandu_notification', 'es'], [$name, $lang]);
        $this->assertSame(get_string('wizard:test:subject', 'local_oksigeniamarandu'), $components[0]['parameters'][1]['text']);
        // The wizard shows what will go: the general notice on a real number, the sample of Meta on a test one.
        set_config('displayphone', '+34 922 000 000', 'local_oksigeniamarandu');
        $this->assertStringContainsString(get_string('wizard:test:subject', 'local_oksigeniamarandu'), test_message::preview());
        set_config('displayphone', '+1 555 179 2486', 'local_oksigeniamarandu');
        $this->assertSame('', test_message::preview());
        $this->assertTrue(test_message::is_test_number('+1 555 179 2486'));
        $this->assertFalse(test_message::is_test_number('+34 922 000 000'));
    }

    /**
     * Notify reaches the numbers that joined for the item, not the others nor those who left.
     */
    public function test_notify_reaches_who_joined(): void {
        global $DB;
        set_config('enablednotices', 'local_oksigeniamarandu/notification', 'local_oksigeniamarandu');
        $this->family('34600000001');
        $this->family('34600000002');
        $this->family('34600000003', 43);
        consent::optout('34600000002', 'keyword', 'wamid.FAKE');

        // The general notice, for a user: every number linked to the user.
        // The language pack of the site is not installed in the tests: the user keeps English.
        $user = $this->getDataGenerator()->create_user(['lang' => 'en']);
        consent::optin_from_message('34600000004', api::invite('core', 0, $user->id), 'wamid.FAKE');
        $count = api::notify(
            'local_oksigeniamarandu',
            'notification',
            ["Colegio\nEjemplo", '  Reunión   el jueves '],
            new \moodle_url('/course/view.php', ['id' => 2]),
            0,
            $user->id
        );
        $this->assertSame(1, $count);
        $row = $DB->get_record(queue::TABLE, []);
        $this->assertSame(['Colegio Ejemplo', 'Reunión el jueves'], json_decode($row->params, true));
        $this->assertSame('queued', $row->status);

        $this->assertSame(1, $this->notify(42));
    }

    /**
     * A notice that is not declared, or with the wrong number of values, is a mistake of the plugin.
     */
    public function test_notify_checks_the_notice(): void {
        try {
            api::notify('local_oksigeniamarandu', 'nothing', []);
            $this->fail('An undeclared notice must throw.');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('not declared', $e->getMessage());
        }
        $this->expectException(\coding_exception::class);
        api::notify('local_oksigeniamarandu', 'notification', ['only one']);
    }

    /**
     * With its template approved, the notice goes as a template with its values and the button of the site.
     */
    public function test_sends_with_the_template(): void {
        global $DB;
        $this->approve();
        $this->family('34600000001');
        $this->notify();
        $api = $this->fake_api();

        $counts = queue::process($api, self::WEDNESDAY);

        $this->assertSame(1, $counts['sent']);
        [$kind, $to, $name, $lang, $components] = $api->sent[0];
        $this->assertSame(
            ['template', '34600000001', 'mrd_local_oksigeniamarandu_notification', 'es'],
            [$kind, $to, $name, $lang]
        );
        $this->assertSame('Reunión el jueves', $components[0]['parameters'][1]['text']);
        $row = $DB->get_record(queue::TABLE, []);
        $this->assertSame($row->token, $components[1]['parameters'][0]['text']);
        $this->assertSame(['sent', 'template', 'wamid.T1'], [$row->status, $row->kind, $row->wamid]);

        // What Meta tells the webhook afterwards.
        queue::status('wamid.T1', 'delivered');
        queue::status('wamid.T1', 'read');
        $row = $DB->get_record(queue::TABLE, ['id' => $row->id]);
        $this->assertSame('read', $row->status);
        $this->assertNotEmpty($row->timedelivered);
    }

    /**
     * Inside the 24 hours after the family wrote, the notice goes as free text, even without a template.
     */
    public function test_free_inside_the_window(): void {
        global $DB;
        $contact = $this->family('34600000001');
        $DB->set_field(consent::CONTACTS, 'lastinbound', self::WEDNESDAY - HOURSECS, ['id' => $contact->id]);
        $this->notify();
        $api = $this->fake_api();

        queue::process($api, self::WEDNESDAY);

        $this->assertSame('text', $api->sent[0][0]);
        $notice = notices::get('local_oksigeniamarandu', 'notification');
        $this->assertStringStartsWith(queue::render($notice, ['Colegio Ejemplo', 'Reunión el jueves'], 'es'), $api->sent[0][2]);
        $this->assertStringContainsString('«Reunión el jueves»', $api->sent[0][2]);
        $this->assertStringContainsString('/local/oksigeniamarandu/go.php?k=', $api->sent[0][2]);
        $this->assertSame(0.0, queue::spent(self::WEDNESDAY));
    }

    /**
     * Without an approved template, the notice waits; switched off, it is dropped.
     */
    public function test_waits_for_the_template_and_drops_what_is_off(): void {
        global $DB;
        $this->family('34600000001');
        $this->notify();
        $api = $this->fake_api();

        $this->assertSame(1, queue::process($api, self::WEDNESDAY)['waiting']);
        $this->assertSame([], $api->sent);

        // What waits is looked at again a while later.
        set_config('enablednotices', '', 'local_oksigeniamarandu');
        $this->assertSame(0, queue::process($api, self::WEDNESDAY)['skipped']);
        $this->assertSame(1, queue::process($api, self::WEDNESDAY + 16 * MINSECS)['skipped']);
        $this->assertSame('disabled', $DB->get_field(queue::TABLE, 'error', []));
    }

    /**
     * WhatsApp has no card: a notice with one goes with its template, as always.
     */
    public function test_card_is_only_for_telegram(): void {
        global $DB;
        $this->approve();
        $contact = $this->family('34600000001');
        queue::add(
            (int)$contact->id,
            notices::get('local_oksigeniamarandu', 'notification'),
            ['Colegio Ejemplo', 'Reunión el jueves'],
            null,
            false,
            DAYSECS,
            self::WEDNESDAY,
            ['title' => 'Menú']
        );
        $api = $this->fake_api();
        $this->assertSame(1, queue::process($api, self::WEDNESDAY)['sent']);
        $this->assertSame('template', $api->sent[0][0]);
        $this->assertSame('template', $DB->get_field(queue::TABLE, 'kind', []));
    }

    /**
     * The quiet hours and the notices a day hold back a notice unless it is urgent, by the plugin or by the site, or each
     * person asks for it.
     */
    public function test_can_wait(): void {
        $row = (object)['component' => 'local_example', 'notice' => 'tomorrow', 'urgent' => 0];
        $notice = (object)['askedfor' => false];
        $this->assertTrue(queue::can_wait($row, $notice, []));
        $this->assertTrue(queue::can_wait($row, null, []));
        $this->assertFalse(queue::can_wait($row, $notice, ['local_example/tomorrow']));
        $this->assertFalse(queue::can_wait((object)(['urgent' => 1] + (array)$row), $notice, []));
        $this->assertFalse(queue::can_wait($row, (object)['askedfor' => true], []));
        $this->assertFalse(notices::get('local_oksigeniamarandu', 'notification')->askedfor);
    }

    /**
     * In the quiet hours and days only urgent notices go out; the rest wait, and expire if they wait too long.
     */
    public function test_quiet_hours(): void {
        global $DB;
        $this->approve();
        $this->family('34600000001');
        $night = self::WEDNESDAY + 11 * HOURSECS;
        $saturday = self::WEDNESDAY + 3 * DAYSECS;
        $this->assertTrue(queue::is_quiet($night));
        $this->assertTrue(queue::is_quiet($saturday));
        $this->assertFalse(queue::is_quiet(self::WEDNESDAY));

        $this->notify();
        $this->notify(42, true);
        $api = $this->fake_api();
        $counts = queue::process($api, $night);
        $this->assertSame([1, 1], [$counts['sent'], $counts['waiting']]);
        $waiting = $DB->get_record(queue::TABLE, ['status' => 'queued']);
        $this->assertEquals($night + 15 * MINSECS, $waiting->timeretry);
        // Three minutes before the quiet hours end, it waits only until they end, not a quarter of an hour.
        $dawn = self::WEDNESDAY + 20 * HOURSECS + 57 * MINSECS + 2;
        $this->assertTrue(queue::is_quiet($dawn));
        $this->assertSame(1, queue::process($api, $dawn)['waiting']);
        $this->assertEquals($dawn + 3 * MINSECS, $DB->get_field(queue::TABLE, 'timeretry', ['id' => $waiting->id]));
        $this->assertSame(1, queue::process($api, $dawn + 3 * MINSECS)['sent']);

        $this->notify();
        $counts = queue::process($api, $night + 3 * DAYSECS);
        $this->assertSame(1, $counts['expired']);
        $this->assertSame(1, $DB->count_records(queue::TABLE, ['status' => 'expired']));
    }

    /**
     * No more notices a day to a family than the site allows; the rest wait for the next day.
     */
    public function test_notices_a_day(): void {
        set_config('capfamily', 2, 'local_oksigeniamarandu');
        $this->approve();
        $this->family('34600000001');
        $this->notify();
        $this->notify();
        $this->notify();

        $counts = queue::process($this->fake_api(), self::WEDNESDAY);

        $this->assertSame([2, 1], [$counts['sent'], $counts['waiting']]);
    }

    /**
     * A notice for the people who work at the site (uncapped) neither stops at the notices a day nor counts for them.
     */
    public function test_uncapped_over_the_notices_a_day(): void {
        set_config('capfamily', 1, 'local_oksigeniamarandu');
        notices::declare_for_tests(['local_oksigeniamarandu' => ['notification' => [
            'examples' => ['Colegio Ejemplo', 'Reunión el jueves'], 'uncapped' => true]]]);
        $this->assertTrue(notices::get('local_oksigeniamarandu', 'notification')->uncapped);
        $this->assertTrue(notices::get('local_oksigeniamarandu', 'chat')->uncapped);
        $this->approve();
        $this->family('34600000001');
        $this->notify();
        $this->notify();
        $this->notify();
        $counts = queue::process($this->fake_api(), self::WEDNESDAY);
        notices::declare_for_tests([]);
        $this->assertSame([3, 0], [$counts['sent'], $counts['waiting']]);
    }

    /**
     * What is urgent, by the plugin or by the site, neither stops at the notices a day nor counts for them.
     */
    public function test_urgent_over_the_notices_a_day(): void {
        set_config('capfamily', 1, 'local_oksigeniamarandu');
        $this->approve();
        $this->family('34600000001');
        $api = $this->fake_api();

        // The urgent one does not use up the only one of the day.
        $this->notify(42, true);
        $this->notify();
        $counts = queue::process($api, self::WEDNESDAY);
        $this->assertSame([2, 0], [$counts['sent'], $counts['waiting']]);

        // With the day used up, an urgent one still goes out and another one waits.
        $this->notify();
        $this->notify(42, true);
        $counts = queue::process($api, self::WEDNESDAY);
        $this->assertSame([1, 1], [$counts['sent'], $counts['waiting']]);

        // The site marks it as urgent: it does not wait any longer, from when it is looked at again.
        set_config('urgentnotices', 'local_oksigeniamarandu/notification', 'local_oksigeniamarandu');
        $counts = queue::process($api, self::WEDNESDAY + HOURSECS);
        $this->assertSame([1, 0], [$counts['sent'], $counts['waiting']]);
    }

    /**
     * At the limit of the month, templates stop and whoever the site said is told, once.
     */
    public function test_limit_of_the_month(): void {
        set_config('capmonth', 0.03, 'local_oksigeniamarandu');
        set_config('costpermessage', 0.02, 'local_oksigeniamarandu');
        // One or more, separated by commas: each hears it.
        set_config('capemail', 'secretaria@example.com, direccion@example.com', 'local_oksigeniamarandu');
        $this->approve();
        $this->family('34600000001');
        $this->family('34600000002', 43);
        $this->notify(42);
        $this->notify(43);
        $sink = $this->redirectEmails();

        $counts = queue::process($this->fake_api(), self::WEDNESDAY);
        queue::process($this->fake_api(), self::WEDNESDAY + MINSECS);

        $this->assertSame([1, 1], [$counts['sent'], $counts['waiting']]);
        $this->assertSame(0.02, queue::spent(self::WEDNESDAY));
        $this->assertSame(['secretaria@example.com', 'direccion@example.com'], array_column($sink->get_messages(), 'to'));
        // On the page, a list with one that is not an address is refused, and a good one kept as written.
        $_POST = ['capemail' => 'secretaria@example.com, no-es-un-correo', 'sesskey' => sesskey()];
        $this->assertArrayHasKey('capemail', limits::save(true));
        $_POST = ['capemail' => ' secretaria@example.com ,direccion@example.com', 'sesskey' => sesskey()];
        $this->assertSame([], limits::save(true));
        $this->assertSame('secretaria@example.com, direccion@example.com', get_config('local_oksigeniamarandu', 'capemail'));
        $_POST = [];
    }

    /**
     * A batch of notices by WhatsApp that costs more than the threshold waits for approval, weighed once it stops growing:
     * approved, it goes; rejected, it ends without going. Telegram never waits, and what waits holds nothing back.
     */
    public function test_batch_waits_for_approval(): void {
        global $DB;
        set_config('bulkthreshold', '0.02', 'local_oksigeniamarandu');
        $this->approve();
        $this->family('34600000001');
        $this->family('34600000002', 43);
        // The site is in Spanish, a pack the tests do not have: the person, in English.
        $boss = $this->getDataGenerator()->create_user(['lang' => 'en']);
        $role = $this->getDataGenerator()->create_role();
        assign_capability('local/oksigeniamarandu:bulkapprove', CAP_ALLOW, $role, \context_system::instance());
        role_assign($role, $boss->id, \context_system::instance());
        $sink = $this->redirectMessages();
        $api = $this->fake_api();

        // Two utility notices cost more than 0.02: in the same minute they wait to be weighed whole, then for approval.
        $this->notify(42);
        $this->notify(43);
        queue::process($api, self::WEDNESDAY);
        $this->assertSame([], $api->sent);
        queue::process($api, self::WEDNESDAY + 2 * MINSECS);
        $this->assertSame([], $api->sent);
        $held = $DB->get_record(bulk::TABLE, ['auto' => 1, 'status' => 'pending'], '*', MUST_EXIST);
        $this->assertSame([2, 0], [(int)$held->whatsapp, (int)$held->userid]);
        $this->assertSame(2, $DB->count_records(queue::TABLE, ['bulkid' => $held->id, 'status' => 'queued']));
        $this->assertSame(1, $sink->count());
        $this->assertSame(1, bulk::export($held)['auto']);

        // Approved, it goes as it was.
        $this->assertTrue(bulk::decide((int)$held->id, true, (int)$boss->id));
        queue::process($api, self::WEDNESDAY + 3 * MINSECS);
        $this->assertCount(2, $api->sent);
        $this->assertSame(2, (int)$DB->get_field(bulk::TABLE, 'sent', ['id' => $held->id]));

        // Rejected, its notices end without going.
        $this->notify(42);
        $this->notify(43);
        queue::process($api, self::WEDNESDAY + 5 * MINSECS);
        $again = $DB->get_record(bulk::TABLE, ['auto' => 1, 'status' => 'pending'], '*', MUST_EXIST);
        $this->assertTrue(bulk::decide((int)$again->id, false, (int)$boss->id, 'Cuesta demasiado'));
        queue::process($api, self::WEDNESDAY + 6 * MINSECS);
        $this->assertCount(2, $api->sent);
        $this->assertSame(['rejected'], array_values(array_unique($DB->get_fieldset_select(
            queue::TABLE,
            'error',
            'bulkid = ?',
            [$again->id]
        ))));

        // Under the threshold, a batch goes at once, without waiting a minute.
        set_config('bulkthreshold', '10', 'local_oksigeniamarandu');
        $this->notify(42);
        $this->notify(43);
        queue::process($api, self::WEDNESDAY + 7 * MINSECS);
        $this->assertCount(4, $api->sent);
        $sink->close();
    }

    /**
     * A refusal of Meta closes the notice as failed, with the reason.
     */
    public function test_failure(): void {
        global $DB;
        $this->approve();
        $this->family('34600000001');
        $this->notify();
        $api = new class ('1110000000', 'fake-token') extends cloud_api {
            /**
             * Meta refuses.
             *
             * @param string $to Number.
             * @param string $template Name.
             * @param string $language Language.
             * @param array $components Values.
             * @return string
             */
            public function send_template(string $to, string $template, string $language, array $components = []): string {
                throw new api_exception('error:recipientnotallowed', null, 131030);
            }
        };

        $this->assertSame(1, queue::process($api, self::WEDNESDAY)['failed']);
        $row = $DB->get_record(queue::TABLE, []);
        $this->assertSame('failed', $row->status);
        $this->assertNotEmpty($row->error);
    }

    /**
     * A client that answers in turn: an error code of Meta, network for a failed connection, or ok.
     *
     * @param array $answers The answers, in order; ok once they run out.
     * @return cloud_api
     */
    private function answering_api(array $answers): cloud_api {
        $api = new class ('1110000000', 'fake-token') extends cloud_api {
            /** @var array What is left to answer. */
            public $answers = [];

            /** @var array What was sent. */
            public $sent = [];

            /**
             * Answers a template message.
             *
             * @param string $to Number.
             * @param string $template Name.
             * @param string $language Language.
             * @param array $components Values.
             * @return string
             */
            public function send_template(string $to, string $template, string $language, array $components = []): string {
                return $this->answer(['template', $to, $template]);
            }

            /**
             * Answers a text message.
             *
             * @param string $to Number.
             * @param string $text Text.
             * @return string
             */
            public function send_text(string $to, string $text): string {
                return $this->answer(['text', $to, $text]);
            }

            /**
             * The next answer.
             *
             * @param array $message What would be sent.
             * @return string The id of the message.
             */
            private function answer(array $message): string {
                $answer = array_shift($this->answers) ?? 'ok';
                if ($answer === 'ok') {
                    $this->sent[] = $message;
                    return 'wamid.T' . count($this->sent);
                }
                if ($answer === 'network') {
                    throw new api_exception('error:network', 'Fake timeout');
                }
                throw new api_exception('error:meta', (object)['code' => $answer, 'message' => 'Fake'], $answer);
            }
        };
        $api->answers = $answers;
        return $api;
    }

    /**
     * What each error of Meta means for the queue.
     */
    public function test_kinds_of_failure(): void {
        $kinds = [];
        foreach ([130429, 131000, 131056, null, 190, 131042, 200, 131047, 132015, 131026, 100] as $code) {
            $e = $code === null ? new api_exception('error:network', 'x') : new api_exception('error:meta', null, $code);
            $kinds[] = queue::failure($e);
        }
        $this->assertSame(['transient', 'transient', 'transient', 'transient', 'account', 'account', 'account', 'window',
            'template', 'final', 'final'], $kinds);
    }

    /**
     * After an error that passes, the notice is tried again later, and fails after the last try.
     */
    public function test_retries(): void {
        global $DB;
        $this->approve();
        $this->family('34600000001');
        $this->notify();
        $api = $this->answering_api([130429, 'network']);
        $now = self::WEDNESDAY;

        $this->assertSame(1, queue::process($api, $now)['waiting']);
        $row = $DB->get_record(queue::TABLE, []);
        $this->assertSame(['queued', 1, $now + MINSECS], [$row->status, (int)$row->attempts, (int)$row->timeretry]);

        // Not before its time.
        $this->assertSame(0, array_sum(queue::process($api, $now + 30)));
        $this->assertCount(1, $api->answers);

        queue::process($api, $now + MINSECS);
        $this->assertSame(2, (int)$DB->get_field(queue::TABLE, 'attempts', []));
        $this->assertSame(1, queue::process($api, $now + 7 * MINSECS)['sent']);
        $row = $DB->get_record(queue::TABLE, []);
        $this->assertSame('sent', $row->status);
        $this->assertNull($row->timeretry);

        // Always busy: after the last try, it has failed.
        $this->notify();
        $api = $this->answering_api(array_fill(0, 5, 131000));
        for ($i = 1; $i <= 5; $i++) {
            queue::process($api, $now + $i * (HOURSECS + MINSECS));
        }
        $this->assertSame(1, $DB->count_records(queue::TABLE, ['status' => 'failed']));
        $this->assertSame([], $api->answers);
    }

    /**
     * A problem of the account stops the queue without spending its notices, tells whom the site said once a day,
     * and the queue goes on by itself when the account works again.
     */
    public function test_account_problem_stops_the_queue(): void {
        global $DB;
        set_config('capemail', 'secretaria@example.com', 'local_oksigeniamarandu');
        $this->approve();
        $this->family('34600000001');
        $this->family('34600000002', 43);
        $this->notify(42);
        $this->notify(43);
        $sink = $this->redirectEmails();
        $now = self::WEDNESDAY;

        $counts = queue::process($this->answering_api([190]), $now);
        $this->assertSame([0, 2], [$counts['sent'], $counts['waiting']]);
        $this->assertSame(2, $DB->count_records(queue::TABLE, ['status' => 'queued', 'attempts' => 0]));
        $this->assertSame(190, queue::blocked()->code);
        $this->assertCount(1, $sink->get_messages());

        // Meanwhile, Meta is not asked every minute (and the second notice is set aside for a while).
        $api = $this->answering_api([]);
        $this->assertSame(1, queue::process($api, $now + 5 * MINSECS)['waiting']);
        $this->assertSame([], $api->sent);

        // Still broken after a while: no second email the same day.
        queue::process($this->answering_api([190]), $now + 16 * MINSECS);
        $this->assertCount(1, $sink->get_messages());

        // Fixed.
        $this->assertSame(2, queue::process($this->answering_api([]), $now + 32 * MINSECS)['sent']);
        $this->assertNull(queue::blocked());
    }

    /**
     * When Meta says the person wants no marketing from the centre, that notice is dropped and the next marketing
     * templates are not tried again; the others go on.
     */
    public function test_no_marketing(): void {
        global $DB;
        $this->approve();
        $DB->set_field(templates::TABLE, 'category', 'MARKETING', []);
        $contact = $this->family('34600000001');
        $this->notify();
        $counts = queue::process($this->answering_api([131050]), self::WEDNESDAY);
        $this->assertSame(1, $counts['skipped']);
        $this->assertTrue($DB->record_exists(consent::OPTOUTS, ['contactid' => $contact->id, 'scope' => queue::MARKETING]));
        $this->notify();
        $api = $this->answering_api([]);
        $this->assertSame(1, queue::process($api, self::WEDNESDAY + MINSECS)['skipped']);
        $this->assertSame([], $api->sent);
        // A utility template still goes.
        $DB->set_field(templates::TABLE, 'category', 'UTILITY', []);
        $this->notify();
        $this->assertSame(1, queue::process($api, self::WEDNESDAY + 2 * MINSECS)['sent']);
    }

    /**
     * When Meta says the 24 hours have passed, the free text becomes the template.
     */
    public function test_window_closed_goes_with_the_template(): void {
        global $DB;
        $this->approve();
        $contact = $this->family('34600000001');
        $DB->set_field(consent::CONTACTS, 'lastinbound', self::WEDNESDAY - HOURSECS, ['id' => $contact->id]);
        $this->notify();
        $api = $this->answering_api([131047]);

        $this->assertSame(1, queue::process($api, self::WEDNESDAY)['waiting']);
        $this->assertSame(1, queue::process($api, self::WEDNESDAY + MINSECS)['sent']);
        $this->assertSame('template', $api->sent[0][0]);
    }

    /**
     * A template Meta has paused stops being used, and its notices wait.
     */
    public function test_paused_template(): void {
        $notice = $this->approve();
        $this->family('34600000001');
        $this->notify();
        $api = $this->answering_api([132015]);

        $this->assertSame(1, queue::process($api, self::WEDNESDAY)['waiting']);
        $this->assertSame('paused', templates::get($notice, 'es')->status);
        $this->assertSame(1, queue::process($api, self::WEDNESDAY + MINSECS)['waiting']);
        $this->assertSame([], $api->sent);
    }
}
