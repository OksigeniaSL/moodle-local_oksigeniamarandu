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

namespace local_oksigeniamarandu\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_oksigeniamarandu\local\notes as notes_store;
use local_oksigeniamarandu\local\proposals;

/**
 * «No entiendo algo» on a page: the notes pinned on its pieces, the help of a piece, whether it made it clear, what the
 * page saw of its notes; and, for whoever looks after the tool, pinning, moving and taking notes away.
 *
 * One service with an action and its data in JSON, so that a plugin that copies the piece declares one.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notes extends external_api {
    /** @var int The most votes on helps of a person in a session. */
    public const VOTES = 40;

    /** @var int The most pieces or notes a session remembers of each kind. */
    private const REMEMBER = 500;
    /**
     * The parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'component' => new external_value(PARAM_COMPONENT, 'The tool, such as local_oksigeniameals'),
            'action' => new external_value(PARAM_ALPHA, 'get, help, vote, seen, pin, remove or move'),
            'data' => new external_value(PARAM_RAW, 'What the action needs, in JSON', VALUE_DEFAULT, '{}'),
        ]);
    }

    /**
     * Does it.
     *
     * @param string $component The tool.
     * @param string $action What to do.
     * @param string $data Its data, in JSON.
     * @return array The answer, in JSON.
     */
    public static function execute(string $component, string $action, string $data = '{}'): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['component' => $component, 'action' => $action,
            'data' => $data]);
        $context = \context_system::instance();
        self::validate_context($context);
        if (isguestuser()) {
            throw new \require_login_exception('A guest does not ask');
        }
        require_capability('local/oksigeniamarandu:propose', $context);
        $component = $params['component'];
        $in = json_decode($params['data'], true);
        $in = is_array($in) ? $in : [];
        $userid = (int)$USER->id;
        // The part of the site the page belongs to, as the tool says it for this person: its notes, its help, its people.
        $scope = proposals::scope($component, $userid, clean_param((string)($in['url'] ?? ''), PARAM_URL));
        $keeper = proposals::can_read($userid, $scope, $component);
        $path = notes_store::path((string)($in['url'] ?? ''));
        $key = notes_store::key((string)($in['name'] ?? ''), (string)($in['label'] ?? ''));
        $ids = array_map('intval', (array)($in['ids'] ?? []));
        $out = [];
        switch ($params['action']) {
            case 'get':
                $notes = notes_store::for_page($component, $path, $userid, $keeper, null, $scope);
                // The notes this page was given: only of them can it say later whether it saw their pieces.
                self::remember('served', $component . '|' . $scope . '|' . $path, array_column($notes, 'id'));
                $out = ['notes' => $notes, 'keeper' => $keeper];
                break;
            case 'help':
                self::remember('helped', $component . '|' . $scope, [$key]);
                $out = ['help' => notes_store::help($component, $key, $scope), 'key' => $key,
                    'canadopt' => $keeper && !notes_store::tool_has_help($component, $key, $scope)];
                break;
            case 'vote':
                // Once a person and piece, on a help they were shown, and a few in a session.
                $voted = self::remembered('voted', $component . '|' . $scope);
                $counted = in_array($key, self::remembered('helped', $component . '|' . $scope), true) &&
                    !in_array($key, $voted, true) && count($voted) < self::VOTES;
                if ($counted) {
                    self::remember('voted', $component . '|' . $scope, [$key]);
                    notes_store::vote($component, $key, !empty($in['clear']), $scope);
                }
                $out = ['ok' => true, 'counted' => $counted];
                break;
            case 'seen':
                // Only of the notes given to this page, and each once in a session.
                $served = self::remembered('served', $component . '|' . $scope . '|' . $path);
                $said = [];
                foreach (['found', 'missing'] as $what) {
                    $before = self::remembered($what, $component . '|' . $scope . '|' . $path);
                    $said[$what] = array_values(array_diff(
                        array_intersect(array_map('intval', (array)($in[$what] ?? [])), $served),
                        $before
                    ));
                    self::remember($what, $component . '|' . $scope . '|' . $path, $said[$what]);
                }
                notes_store::seen($said['found'], $said['missing'], $path, null, $component, $scope);
                $out = ['ok' => true];
                break;
            case 'pin':
            case 'remove':
            case 'move':
                if (!$keeper) {
                    $capability = 'local/oksigeniamarandu:proposals';
                    throw new \required_capability_exception($context, $capability, 'nopermissions', '');
                }
                if ($params['action'] === 'pin') {
                    $out = ['id' => notes_store::pin(
                        $component,
                        $key,
                        (string)($in['label'] ?? ''),
                        $path,
                        (string)($in['text'] ?? ''),
                        $userid,
                        $scope
                    )];
                } else if ($params['action'] === 'remove') {
                    $out = ['count' => notes_store::remove(notes_store::within($ids, $component, $scope))];
                } else {
                    $out = ['count' => notes_store::move(
                        notes_store::within($ids, $component, $scope),
                        $key,
                        (string)($in['label'] ?? ''),
                        $path
                    )];
                }
                break;
            default:
                throw new \invalid_parameter_exception('Unknown action: ' . $params['action']);
        }
        return ['json' => json_encode($out, JSON_UNESCAPED_UNICODE)];
    }

    /**
     * Remember in the session of the person some pieces or notes of a kind, under a key.
     *
     * @param string $kind served, helped, voted, found or missing.
     * @param string $key The tool, its scope and, for notes, the page.
     * @param array $values
     */
    private static function remember(string $kind, string $key, array $values): void {
        global $SESSION;
        if (!$values) {
            return;
        }
        $all = (array)($SESSION->local_oksigeniamarandu_notes ?? []);
        $list = array_values(array_unique(array_merge((array)($all[$kind][$key] ?? []), $values), SORT_REGULAR));
        $all[$kind][$key] = array_slice($list, -self::REMEMBER);
        $SESSION->local_oksigeniamarandu_notes = $all;
    }

    /**
     * What the session of the person remembers of a kind, under a key.
     *
     * @param string $kind
     * @param string $key
     * @return array
     */
    private static function remembered(string $kind, string $key): array {
        global $SESSION;
        return (array)(((array)($SESSION->local_oksigeniamarandu_notes ?? []))[$kind][$key] ?? []);
    }

    /**
     * What it returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'json' => new external_value(PARAM_RAW, 'The answer, in JSON'),
        ]);
    }
}
