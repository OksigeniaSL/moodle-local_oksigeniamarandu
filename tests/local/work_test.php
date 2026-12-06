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
 * Tests of the card of the channel on the dashboard. Chats, channels and posts are made up.
 *
 * @package    local_oksigeniamarandu
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\work
 */
#[\PHPUnit\Framework\Attributes\CoversClass(work::class)]
final class work_test extends \advanced_testcase {
    /** A Wednesday at 11:00 in Madrid: in the hours of review and of the channel. */
    private const WEDNESDAY = 1793181600;

    /**
     * A site with its bot and its channel, Madrid time, a made-up plugin that posts and the admin as reviewer.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setTimezone('Europe/Madrid');
        set_config('telegramtoken', \core\encryption::encrypt('123456789:' . str_repeat('A', 35)), 'local_oksigeniamarandu');
        set_config('telegrambot', 'example_school_bot', 'local_oksigeniamarandu');
        set_config('channelid', '-1001234567890', 'local_oksigeniamarandu');
        set_config('channeltitle', 'Escuela Ejemplo', 'local_oksigeniamarandu');
        set_config('channelusername', 'escuelaejemplo', 'local_oksigeniamarandu');
        channel::declare_for_tests(['local_example' => ['open_day' => []]]);
        consent::optin_from_message('tg:555', api::invite('core', 0, (int)get_admin()->id), 'join');
    }

    /**
     * The tests forget their kinds.
     */
    protected function tearDown(): void {
        channel::declare_for_tests([]);
        parent::tearDown();
    }

    /**
     * A post to review.
     *
     * @param string $title Its title.
     * @param int $when Its time.
     * @param bool $urgent Whether it is urgent.
     * @return int Its id.
     */
    private function post(string $title, int $when, bool $urgent = false): int {
        return channel::post('local_example', 'open_day', ['title' => $title], $when, $urgent, '', null, self::WEDNESDAY);
    }

    /**
     * Only whoever may review sees the card; a site without a channel and nothing waiting shows none.
     */
    public function test_who_and_when(): void {
        global $DB;
        $admin = (int)get_admin()->id;
        $somebody = (int)$this->getDataGenerator()->create_user()->id;
        $manager = (int)$this->getDataGenerator()->create_user()->id;
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $manager, \context_system::instance());

        $this->assertSame([], work::for_user($somebody, self::WEDNESDAY));
        [$card] = work::for_user($admin, self::WEDNESDAY);
        $this->assertSame('local_oksigeniamarandu-channel', $card['key']);
        $this->assertSame('Telegram channel', $card['title']);
        $this->assertStringEndsWith('/local/oksigeniamarandu/channel.php', $card['url']);
        $this->assertSame('Nothing posted yet', $card['status']);
        $this->assertSame([], $card['alerts']);
        $this->assertSame([['label' => 'Open in Telegram', 'url' => 'https://t.me/escuelaejemplo']], $card['actions']);
        $this->assertCount(1, work::for_user($manager, self::WEDNESDAY));

        channel::disconnect();
        $this->assertSame([], work::for_user($admin, self::WEDNESDAY));
    }

    /**
     * Each post waiting for its review is something to do: urgent if only the review holds it back, for today if its
     * time has not come; the problems of the channel first.
     */
    public function test_alerts(): void {
        global $DB;
        $admin = (int)get_admin()->id;
        $this->post('Open day', self::WEDNESDAY + DAYSECS);
        $this->post('School trip', self::WEDNESDAY - HOURSECS);

        // Before it reaches whoever reviews (on Tuesday night, out of the hours of review), it is not something to do yet:
        // the line says when it will.
        [$card] = work::for_user($admin, self::WEDNESDAY - 14 * HOURSECS);
        $this->assertSame([], $card['alerts']);
        $this->assertSame('2 to review tomorrow at 8:00', $card['status']);

        // Once it reached their chat, it is.
        $DB->set_field(channel::TABLE, 'timereview', self::WEDNESDAY, []);
        [$card] = work::for_user($admin, self::WEDNESDAY);
        $this->assertSame('2 to review', $card['status']);
        $this->assertSame(['urgent', work::level('attend')], array_column($card['alerts'], 'level'));
        $this->assertSame([
            '“School trip” is waiting for your review on Telegram; it goes out as soon as you say yes.',
            '“Open day” is waiting for your review on Telegram; it goes out tomorrow at 11:00.',
        ], array_column($card['alerts'], 'text'));
        $this->assertStringEndsWith('/local/oksigeniamarandu/channel.php#mrd-review', $card['alerts'][0]['url']);
        // The deadline of each: when it goes out if it is said yes.
        $this->assertSame([self::WEDNESDAY, self::WEDNESDAY + DAYSECS], array_column($card['alerts'], 'due'));

        set_config('channelproblem', 'norights', 'local_oksigeniamarandu');
        [$card] = work::for_user($admin, self::WEDNESDAY);
        $problem = 'The bot can no longer post in the channel: give it “Manage messages” again.';
        $this->assertSame($problem, $card['alerts'][0]['text']);
        $this->assertSame('urgent', $card['alerts'][0]['level']);
        $this->assertSame(self::WEDNESDAY, $card['alerts'][0]['due']);

        // More than three, in one line; without the channel, what waits is still told.
        $this->post('Book of the month', self::WEDNESDAY + 2 * DAYSECS);
        $this->post('Concert', self::WEDNESDAY + 3 * DAYSECS, true);
        channel::disconnect();
        [$card] = work::for_user($admin, self::WEDNESDAY);
        $this->assertSame([
            'The channel is not connected: what is waiting does not go out.',
            '4 posts are waiting for your review.',
        ], array_column($card['alerts'], 'text'));
        $this->assertSame(['urgent', 'urgent'], array_column($card['alerts'], 'level'));
        $this->assertSame([self::WEDNESDAY, self::WEDNESDAY], array_column($card['alerts'], 'due'));
        $this->assertSame([], $card['actions']);
        // How many wait in each line, for the bubble of the door: the channel that stops it, one; the posts, four.
        $this->assertSame([1, 4], array_column($card['alerts'], 'count'));
    }

    /**
     * The door of the mail, for whoever runs the site and only while something waits: a mailbox that has not been read
     * for half an hour (not a moment's failure), and mails that keep failing; each with how many, and the mailboxes as
     * something new.
     */
    public function test_mail(): void {
        global $DB;
        $admin = (int)get_admin()->id;
        $now = self::WEDNESDAY;
        $mail = fn() => array_values(array_filter(
            work::for_user($admin, $now),
            fn($card) => $card['key'] === 'local_oksigeniamarandu-mail'
        ));
        $this->assertSame([], $mail());
        $state = ['host' => 'imap.example.org:993', 'user' => 'cocina@example.org', 'pass' => '', 'since' => 0,
            'error' => 'AUTHENTICATIONFAILED', 'failsince' => $now - 600];
        set_config('mailinboxes', json_encode(['local_oksigeniamarandu' => $state]), 'local_oksigeniamarandu');
        $this->assertSame([], $mail());
        $state['failsince'] = $now - HOURSECS;
        set_config('mailinboxes', json_encode(['local_oksigeniamarandu' => $state]), 'local_oksigeniamarandu');
        foreach (['a@example.com', 'b@example.com'] as $email) {
            $DB->insert_record(mail\mailer::TABLE, (object)['email' => $email, 'subject' => 'Hola', 'status' => 'queued',
                'waiting' => 'retry', 'error' => "SMTP connect() failed.\r\n", 'timequeued' => $now - HOURSECS]);
        }
        [$card] = $mail();
        $this->assertSame(['urgent', 'urgent'], array_column($card['alerts'], 'level'));
        $this->assertStringContainsString('cocina@example.org', $card['alerts'][0]['text']);
        $this->assertStringContainsString('AUTHENTICATIONFAILED', $card['alerts'][0]['text']);
        $this->assertSame('2 mails do not go out: SMTP connect() failed.', $card['alerts'][1]['text']);
        $this->assertSame([1, 2], array_column($card['alerts'], 'count'));
        $this->assertSame(
            [['label' => 'See the mailboxes', 'url' => $card['actions'][0]['url'], 'new' => true, 'count' => 1]],
            $card['actions']
        );
        $this->assertStringEndsWith('/local/oksigeniamarandu/mail.php#mrd-senders', $card['actions'][0]['url']);
        // Nobody else sees it.
        $somebody = (int)$this->getDataGenerator()->create_user()->id;
        $this->assertSame([], work::for_user($somebody, $now));
    }

    /**
     * What was decided leaves the card, and what goes next is counted.
     */
    public function test_decided(): void {
        global $DB;
        $admin = (int)get_admin()->id;
        $id = $this->post('Open day', self::WEDNESDAY + DAYSECS);
        channel::decide($DB->get_record(channel::TABLE, ['id' => $id]), true, $admin, null, self::WEDNESDAY);

        [$card] = work::for_user($admin, self::WEDNESDAY);
        $this->assertSame('1 to go out', $card['status']);
        $this->assertSame([], $card['alerts']);
    }

    /**
     * The card is kept for a minute, and forgotten as soon as a post changes.
     */
    public function test_kept(): void {
        global $DB;
        $admin = (int)get_admin()->id;
        $this->assertSame('Nothing posted yet', work::for_user($admin)[0]['status']);

        // Written behind the back of the channel: the card kept stays.
        $DB->insert_record(channel::TABLE, (object)['component' => 'local_example', 'kind' => 'open_day', 'sourcekey' => '',
            'content' => json_encode(['title' => 'Open day']), 'urgent' => 0, 'status' => 'review', 'token' => 'abcdefghij',
            'timeplanned' => time(), 'timecreated' => time(), 'timemodified' => time(), 'timereview' => time()]);
        $this->assertSame('Nothing posted yet', work::for_user($admin)[0]['status']);

        // Any change of a post through the channel forgets it.
        $this->post('School trip', time() + WEEKSECS);
        $this->assertStringStartsWith('1 to review', work::for_user($admin)[0]['status']);
    }

    /**
     * The life of the channel for whoever runs it: how many it has, how many joined this week, and what went out this
     * week with its reactions.
     */
    public function test_life(): void {
        global $DB;
        $admin = (int)get_admin()->id;
        $DB->insert_record(channel::STATS, (object)['timeday' => self::WEDNESDAY - WEEKSECS - 11 * HOURSECS, 'members' => 213]);
        $DB->insert_record(channel::STATS, (object)['timeday' => self::WEDNESDAY - 11 * HOURSECS, 'members' => 225]);
        foreach ([['👍' => 30, '❤' => 15], []] as $i => $reactions) {
            $id = $this->post('Post ' . $i, self::WEDNESDAY - DAYSECS);
            $DB->update_record(channel::TABLE, (object)['id' => $id, 'status' => 'published',
                'timepublished' => self::WEDNESDAY - ($i + 1) * DAYSECS, 'reactions' => json_encode($reactions)]);
        }
        [$card] = work::for_user($admin, self::WEDNESDAY);
        $this->assertSame('225 in the channel (+12 this week); this week, 2 posts, 45 reactions', $card['status']);
    }

    /**
     * Each line says its class to a block that knows them (urgent, attend, review); to one before them, what is not urgent
     * is of today.
     */
    public function test_level(): void {
        $board = '\\block_oksigeniatembiapo\\local\\board';
        $classes = class_exists($board) && defined($board . '::CONTRACT') && constant($board . '::CONTRACT') >= 4;
        $this->assertSame('urgent', work::level('urgent'));
        $this->assertSame($classes ? 'attend' : 'today', work::level('attend'));
        $this->assertSame($classes ? 'review' : 'today', work::level('review'));
    }
}
