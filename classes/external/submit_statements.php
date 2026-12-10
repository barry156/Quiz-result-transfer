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

namespace local_h5p_results_transfer\external;

use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use core_xapi\handler;
use core_xapi\local\statement;
use core_xapi\local\statement\item_activity;
use moodle_exception;

/**
 * Receives xAPI statements from an external system and stores them in an H5P activity.
 *
 * Moodle's own endpoint (core_xapi_statement_post) only accepts statements of the
 * logged-in user. Here a trusted system account submits results on behalf of the
 * learners, so the H5P content can run outside Moodle while grades end up in the
 * gradebook. Storage, attempts and grading are delegated to mod_h5pactivity.
 *
 * @package    local_h5p_results_transfer
 * @copyright  2023 Barry Mamadou Siradio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submit_statements extends external_api {
    /** Maximum number of statements accepted in one request. */
    public const MAX_STATEMENTS = 100;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id of the H5P activity'),
            'statements' => new external_value(
                PARAM_RAW,
                'One xAPI statement or an array of statements as JSON. The actor is identified by "mbox" (e-mail).'
            ),
        ]);
    }

    /**
     * Validate the statements and pass them to the H5P activity.
     *
     * Statements are processed in the given order: a statement without subContentId
     * starts a new attempt, the following ones with subContentId belong to it.
     *
     * @param int $cmid course module id of the H5P activity
     * @param string $statements JSON
     * @return array per statement whether it was accepted, and why not
     */
    public static function execute(int $cmid, string $statements): array {
        [
            'cmid' => $cmid,
            'statements' => $statements,
        ] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid, 'statements' => $statements]);

        $cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
        if ($cm->modname !== 'h5pactivity') {
            throw new moodle_exception('error:notanh5pactivity', 'local_h5p_results_transfer', '', $cmid);
        }
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('local/h5p_results_transfer:submit', $context);

        $items = self::decode($statements);
        $handler = handler::create('mod_h5pactivity');

        $results = [];
        foreach ($items as $index => $data) {
            try {
                $statement = self::to_activity_statement($data, $context->id);
                $accepted = $handler->process_statements([$statement])[0] ?? false;
                $results[] = [
                    'index' => $index,
                    'accepted' => $accepted,
                    'error' => $accepted ? '' : get_string('error:notprocessed', 'local_h5p_results_transfer'),
                ];
            } catch (moodle_exception $e) {
                // Includes core_xapi\xapi_exception: unknown learner, missing verb, malformed object...
                $results[] = ['index' => $index, 'accepted' => false, 'error' => $e->getMessage()];
            }
        }

        return [
            'accepted' => count(array_filter(array_column($results, 'accepted'))),
            'statements' => $results,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'accepted' => new external_value(PARAM_INT, 'Number of accepted statements'),
            'statements' => new external_multiple_structure(
                new external_single_structure([
                    'index' => new external_value(PARAM_INT, 'Position of the statement in the request'),
                    'accepted' => new external_value(PARAM_BOOL, 'Whether the result was stored'),
                    'error' => new external_value(PARAM_TEXT, 'Reason when not accepted'),
                ])
            ),
        ]);
    }

    /**
     * Decode the request body into a list of raw statements.
     *
     * @param string $json
     * @return \stdClass[]
     */
    private static function decode(string $json): array {
        $decoded = json_decode($json);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new moodle_exception('error:invalidjson', 'local_h5p_results_transfer', '', json_last_error_msg());
        }
        $items = is_array($decoded) ? $decoded : [$decoded];
        if (count($items) === 0) {
            throw new moodle_exception('error:nostatements', 'local_h5p_results_transfer');
        }
        if (count($items) > self::MAX_STATEMENTS) {
            throw new moodle_exception('error:toomanystatements', 'local_h5p_results_transfer', '', self::MAX_STATEMENTS);
        }
        foreach ($items as $item) {
            if (!$item instanceof \stdClass) {
                throw new moodle_exception('error:notanobject', 'local_h5p_results_transfer');
            }
        }
        return array_values($items);
    }

    /**
     * Build a statement whose object points to the H5P activity in Moodle.
     *
     * The external system uses its own activity ids. They are replaced by the context
     * id that mod_h5pactivity expects, keeping the "?subContentId=" part that
     * identifies questions inside the content.
     *
     * @param \stdClass $data raw xAPI statement
     * @param int $contextid context id of the H5P activity
     * @return statement
     */
    private static function to_activity_statement(\stdClass $data, int $contextid): statement {
        // Resolves the learner from the actor; throws if the user does not exist.
        $statement = statement::create_from_data($data);

        $object = $statement->get_object();
        if (!$object instanceof item_activity) {
            throw new moodle_exception('error:notanactivity', 'local_h5p_results_transfer');
        }

        $query = parse_url($object->get_id(), PHP_URL_QUERY) ?? '';
        parse_str($query, $params);
        $id = (string) $contextid;
        if (!empty($params['subContentId']) && is_string($params['subContentId'])) {
            $id .= '?subContentId=' . clean_param($params['subContentId'], PARAM_ALPHANUMEXT);
        }
        $statement->set_object(item_activity::create_from_id($id, $object->get_definition()));

        return $statement;
    }
}
