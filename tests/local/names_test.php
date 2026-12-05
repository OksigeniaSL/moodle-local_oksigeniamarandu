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
 * Tests of what Marandu calls a person: the name they go by, or their first name. The people are made up.
 *
 * @package    local_oksigeniamarandu
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniamarandu\local\names
 */
#[\PHPUnit\Framework\Attributes\CoversClass(names::class)]
final class names_test extends \advanced_testcase {
    /**
     * The alternate name of a person of the staff, else the first name, whether Oksigenia Family is there or not: the
     * alternate name of anybody else is not to be trusted. Nothing without an account. The piece of the suggestions,
     * which works in any plugin, says the same.
     */
    public function test_call(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $plain = $gen->create_user(['firstname' => 'María Victoria', 'lastname' => 'Rojas', 'alternatename' => '']);
        $goesby = $gen->create_user(['firstname' => 'Francisco Javier', 'lastname' => 'Luis', 'alternatename' => 'Fran']);
        $student = $gen->create_user(['firstname' => 'Pablo', 'lastname' => 'Ruiz', 'alternatename' => 'el mejor']);
        $course = $gen->create_course();
        $gen->enrol_user($goesby->id, $course->id, 'editingteacher');
        $gen->enrol_user($student->id, $course->id, 'student');

        $this->assertTrue(names::staff((int)$goesby->id));
        $this->assertFalse(names::staff((int)$student->id));
        $this->assertSame('María Victoria', names::call($plain));
        $this->assertSame('Fran', names::call($goesby));
        $this->assertSame('Pablo', names::call($student));
        $this->assertSame('', names::call(null));
        $this->assertSame('', names::call((object)['firstname' => 'Ana']));
        $this->assertSame('María Victoria', proposals::call_name($plain));
        $this->assertSame('Fran', proposals::call_name($goesby));
        $this->assertSame('Pablo', proposals::call_name($student));
        $this->assertSame('', proposals::call_name(null));
    }

    /**
     * With Oksigenia Family 0.3.48 or later, the name of their family records goes first.
     */
    public function test_call_family(): void {
        if (!method_exists('\local_oksigeniafamily\api', 'call_name_of_user')) {
            $this->markTestSkipped('Oksigenia Family 0.3.48 or later is not installed.');
        }
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Raquel María', 'alternatename' => '']);
        $familyid = \local_oksigeniafamily\api::create_family();
        \local_oksigeniafamily\api::add_adult($familyid, ['firstname' => 'Raquel María', 'usename' => 'Raquel',
            'userid' => (int)$user->id]);

        $this->assertSame('Raquel', names::call($user));
        $this->assertSame('Raquel', proposals::call_name($user));
    }
}
