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
 * Web service functions and the predefined service.
 *
 * @package    local_h5p_results_transfer
 * @copyright  2023 Barry Mamadou Siradio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_h5p_results_transfer_submit_statements' => [
        'classname' => \local_h5p_results_transfer\external\submit_statements::class,
        'description' => 'Submit xAPI statements of an H5P activity on behalf of the learners.',
        'type' => 'write',
        'capabilities' => 'local/h5p_results_transfer:submit',
    ],
];

$services = [
    'H5P results transfer' => [
        'functions' => ['local_h5p_results_transfer_submit_statements'],
        'shortname' => 'local_h5p_results_transfer',
        // Disabled until an administrator enables it, and only for authorised users.
        'enabled' => 0,
        'restrictedusers' => 1,
        'downloadfiles' => 0,
        'uploadfiles' => 0,
    ],
];
