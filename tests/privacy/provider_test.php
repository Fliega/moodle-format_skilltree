<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Tests for the privacy provider.
 *
 * @package    format_skilltree
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_skilltree\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;

/**
 * Tests for the privacy provider.
 *
 * @package    format_skilltree
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \format_skilltree\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * The view preference is described.
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('format_skilltree'))->get_collection();
        $this->assertCount(1, $items);
        $this->assertSame(provider::PREFERENCE_VIEW, $items[0]->get_name());
    }

    /**
     * The view preference is exported when set.
     */
    public function test_export_user_preferences(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        provider::export_user_preferences((int) $user->id);
        $this->assertFalse(writer::with_context(\context_system::instance())->has_any_data());

        set_user_preference(provider::PREFERENCE_VIEW, 'list', $user);
        provider::export_user_preferences((int) $user->id);
        $prefs = writer::with_context(\context_system::instance())->get_user_preferences('format_skilltree');
        $this->assertSame('list', $prefs->{provider::PREFERENCE_VIEW}->value);
    }
}
