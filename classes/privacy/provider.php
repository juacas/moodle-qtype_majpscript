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
 * Privacy provider for MAJPScript's shared JPScript contexts.
 *
 * @package    qtype_majpscript
 * @copyright  2026 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace qtype_majpscript\privacy;

use qtype_numericaljps\privacy\jpscript_context_privacy_base;

/**
 * Delegate shared context ownership, export, execution logs and erasure.
 *
 * MAJPScript has no user preferences of its own. Numerical question preferences
 * remain exclusively in the Numerical JPScript provider.
 *
 * @copyright  2026 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider extends jpscript_context_privacy_base {
    /**
     * Use MAJPScript's language strings in this component's privacy export.
     *
     * @return string Frankenstyle component name.
     */
    protected static function privacy_component(): string {
        return 'qtype_majpscript';
    }
}
