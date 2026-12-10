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
 * English strings.
 *
 * @package    local_h5p_results_transfer
 * @copyright  2023 Barry Mamadou Siradio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['error:invalidjson'] = 'The statements are not valid JSON: {$a}';
$string['error:notanactivity'] = 'The statement object must be an xAPI activity.';
$string['error:notanh5pactivity'] = 'The course module {$a} is not an H5P activity.';
$string['error:notanobject'] = 'Each statement must be a JSON object.';
$string['error:nostatements'] = 'The request contains no statements.';
$string['error:notprocessed'] = 'The statement was not accepted. Check that the learner is enrolled, tracking is enabled and the statement has a result with the verb "answered" or "completed".';
$string['error:toomanystatements'] = 'At most {$a} statements can be sent in one request.';
$string['h5p_results_transfer:submit'] = 'Submit H5P results on behalf of learners';
$string['pluginname'] = 'H5P results transfer';
$string['privacy:metadata'] = 'The plugin does not store personal data. Results are stored by the H5P activity (mod_h5pactivity).';
