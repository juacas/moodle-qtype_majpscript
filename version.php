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
 * Version metadata for the MAJPScript question type.
 *
 * @package    qtype_majpscript
 * @copyright  2025 Juan Pablo de Castro <juan.pablo.de.castro@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
defined('MOODLE_INTERNAL') || die();

$plugin->component = 'qtype_majpscript';
$plugin->version   = 2026102700;
$plugin->requires  = 2024100700;        // 4.5 but effective Moodle minimum comes from numericaljps.
$plugin->maturity  = MATURITY_STABLE;    // Initial alpha release.
$plugin->release   = '0.1.0';
$plugin->dependencies = [
    'qtype_multianswer' => 2022041900, // Requires the standard multianswer question type.
    'qtype_numericaljps' => 2026102700,
];
