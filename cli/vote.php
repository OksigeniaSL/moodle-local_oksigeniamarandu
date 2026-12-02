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
 * The votes of the groups: the number they go out from, the names of their two templates in Meta, and the templates
 * themselves, sent to Meta for review in the language of the site with the address of the ballots of this site.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_oksigeniamarandu\local\api_exception;
use local_oksigeniamarandu\local\cloud_api;
use local_oksigeniamarandu\local\votes;

[$options, $unrecognised] = cli_get_params([
    'help' => false,
    'status' => false,
    'phone' => null,
    'template-open' => null,
    'template-result' => null,
    'lang' => null,
    'create-templates' => false,
], ['h' => 'help']);

if ($options['help'] || $unrecognised) {
    echo "The votes of the groups, by WhatsApp.

--status             The number the ballots go out from, the names and language of the two templates.
--phone=ID           The id Meta gives to the number the votes go out from (of the same account of the site);
                     empty, the number of the site. Checked with Meta before it is kept.
--template-open=NAME The name in Meta of the template of the ballot (vote_invite unless set).
--template-result=NAME The name in Meta of the template of the result (vote_outcome unless set).
--lang=CODE          The language of the two templates in Meta (the one of the site unless set), such as es.
--create-templates   Sends the two templates to Meta for review, with the names and language above.
";
    exit($unrecognised ? 1 : 0);
}

$component = 'local_oksigeniamarandu';
if ($options['template-open'] !== null) {
    set_config('votetplopen', clean_param($options['template-open'], PARAM_ALPHANUMEXT), $component);
}
if ($options['template-result'] !== null) {
    set_config('votetplresult', clean_param($options['template-result'], PARAM_ALPHANUMEXT), $component);
}
if ($options['lang'] !== null) {
    set_config('votetpllang', clean_param($options['lang'], PARAM_ALPHANUMEXT), $component);
}
if ($options['phone'] !== null) {
    $phoneid = preg_replace('/[^0-9]/', '', (string)$options['phone']);
    if ($phoneid !== '') {
        try {
            cloud_api::from_config();
            $config = get_config($component);
            $check = new cloud_api(
                $phoneid,
                \core\encryption::decrypt($config->accesstoken),
                empty($config->graphversion) ? cloud_api::DEFAULT_GRAPH_VERSION : $config->graphversion
            );
            $number = $check->get_phone_number();
            echo "Votes go out from {$number['number']} ({$number['name']}).\n";
        } catch (api_exception $e) {
            cli_error('Meta does not take that number: ' . $e->getMessage());
        }
    }
    set_config('votephoneid', $phoneid, $component);
}
if ($options['create-templates']) {
    $wabaid = (string)get_config($component, 'wabaid');
    foreach (votes::template_payloads() as $payload) {
        try {
            $answer = cloud_api::from_config()->create_template($wabaid, $payload);
            echo $payload['name'], ': ', $answer['status'] ?? '', ' ', $answer['category'] ?? '', "\n";
        } catch (api_exception $e) {
            echo $payload['name'], ': ', $e->getMessage(), "\n";
        }
    }
}
if (
    $options['status'] || ($options['phone'] === null && !$options['create-templates']
        && $options['template-open'] === null && $options['template-result'] === null && $options['lang'] === null)
) {
    $phoneid = (string)get_config($component, 'votephoneid');
    echo 'Number: ', $phoneid !== '' ? $phoneid : 'the one of the site', "\n";
    echo 'Templates: ', votes::template('open'), ', ', votes::template('result'), ' (', votes::language(), ")\n";
}
