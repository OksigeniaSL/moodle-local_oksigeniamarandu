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
 * A plugin that hears what became of its notices, and is asked about each item of a send to many, for the tests.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class listening_plugin {
    /** @var array What it heard: the notice, the item, the channel, what became of it and why. */
    public static $heard = [];

    /** @var callable|null What it says of each item of a send; null to say nothing of it. */
    public static $item = null;

    /** @var array The answers to its sends it heard: the send, the item and the answer. */
    public static $answers = [];

    /** @var array What it heard written in the chat: the number, the text, the time, the conversation and the message. */
    public static $chat = [];

    /** @var array What it heard answered in the chat: the number, the text, the time, the conversation, the message, the
     * user and the template. */
    public static $chatout = [];

    /** @var bool Whether it fails when it hears something written in the chat. */
    public static $chatfails = false;

    /** @var array What it heard of its mails: the address, the event, why, its reference and when. */
    public static $mail = [];

    /** @var array The ways out of its mails it heard: the address, the kind and whether it left. */
    public static $optout = [];

    /** @var array The «no» of its numbers it heard: the item, the channel, whether it is out, where and what it covers. */
    public static $numberout = [];

    /** @var array The answers to its mails it heard, as Marandu tells them. */
    public static $mailin = [];

    /**
     * Forgets everything.
     */
    public static function forget(): void {
        self::$heard = [];
        self::$item = null;
        self::$mailin = [];
        self::$answers = [];
        self::$chat = [];
        self::$chatout = [];
        self::$chatfails = false;
        self::$mail = [];
        self::$optout = [];
        self::$numberout = [];
    }
}
