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
 * Administration: the WhatsApp account of the site and the test message.
 *
 * @package    local_oksigeniamarandu
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('localplugins', new admin_category(
        'local_oksigeniamarandu',
        new lang_string('pluginname', 'local_oksigeniamarandu')
    ));

    $ADMIN->add('local_oksigeniamarandu', new admin_externalpage(
        'local_oksigeniamarandu_panel',
        new lang_string('panel', 'local_oksigeniamarandu'),
        new moodle_url('/local/oksigeniamarandu/index.php')
    ));

    $ADMIN->add('local_oksigeniamarandu', new admin_externalpage(
        'local_oksigeniamarandu_wizard',
        new lang_string('wizard', 'local_oksigeniamarandu'),
        new moodle_url('/local/oksigeniamarandu/wizard.php')
    ));

    $settings = new admin_settingpage(
        'local_oksigeniamarandu_account',
        new lang_string('settings:account', 'local_oksigeniamarandu')
    );
    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading(
            'local_oksigeniamarandu/accountintro',
            '',
            new lang_string('settings:account_intro', 'local_oksigeniamarandu')
        ));
        $settings->add(new admin_setting_configtext(
            'local_oksigeniamarandu/phonenumberid',
            new lang_string('settings:phonenumberid', 'local_oksigeniamarandu'),
            new lang_string('settings:phonenumberid_desc', 'local_oksigeniamarandu'),
            '',
            '/^[0-9]*$/'
        ));
        $settings->add(new admin_setting_configtext(
            'local_oksigeniamarandu/wabaid',
            new lang_string('settings:wabaid', 'local_oksigeniamarandu'),
            new lang_string('settings:wabaid_desc', 'local_oksigeniamarandu'),
            '',
            '/^[0-9]*$/'
        ));
        $settings->add(new admin_setting_encryptedpassword(
            'local_oksigeniamarandu/accesstoken',
            new lang_string('settings:accesstoken', 'local_oksigeniamarandu'),
            new lang_string('settings:accesstoken_desc', 'local_oksigeniamarandu')
        ));
        $settings->add(new admin_setting_configtext(
            'local_oksigeniamarandu/graphversion',
            new lang_string('settings:graphversion', 'local_oksigeniamarandu'),
            new lang_string('settings:graphversion_desc', 'local_oksigeniamarandu'),
            \local_oksigeniamarandu\local\cloud_api::DEFAULT_GRAPH_VERSION,
            '/^v[0-9]+\.[0-9]+$/'
        ));
        $settings->add(new admin_setting_configtext(
            'local_oksigeniamarandu/displayphone',
            new lang_string('settings:displayphone', 'local_oksigeniamarandu'),
            new lang_string('settings:displayphone_desc', 'local_oksigeniamarandu'),
            '',
            '/^\+?[0-9 ]*$/'
        ));

        $settings->add(new admin_setting_heading(
            'local_oksigeniamarandu/webhookheading',
            new lang_string('settings:webhook', 'local_oksigeniamarandu'),
            new lang_string(
                'settings:webhook_intro',
                'local_oksigeniamarandu',
                (new moodle_url('/local/oksigeniamarandu/webhook.php'))->out(false)
            )
        ));
        $settings->add(new admin_setting_configtext(
            'local_oksigeniamarandu/verifytoken',
            new lang_string('settings:verifytoken', 'local_oksigeniamarandu'),
            new lang_string('settings:verifytoken_desc', 'local_oksigeniamarandu'),
            '',
            PARAM_ALPHANUMEXT
        ));
        $settings->add(new admin_setting_encryptedpassword(
            'local_oksigeniamarandu/appsecret',
            new lang_string('settings:appsecret', 'local_oksigeniamarandu'),
            new lang_string('settings:appsecret_desc', 'local_oksigeniamarandu')
        ));
        $settings->add(new admin_setting_configtext(
            'local_oksigeniamarandu/forwardurl',
            new lang_string('settings:forwardurl', 'local_oksigeniamarandu'),
            new lang_string('settings:forwardurl_desc', 'local_oksigeniamarandu'),
            '',
            PARAM_URL
        ));

        $settings->add(new admin_setting_heading(
            'local_oksigeniamarandu/keywordsheading',
            new lang_string('settings:keywords', 'local_oksigeniamarandu'),
            new lang_string('settings:keywords_intro', 'local_oksigeniamarandu')
        ));
        $settings->add(new admin_setting_configtext(
            'local_oksigeniamarandu/optinkeywords',
            new lang_string('settings:optinkeywords', 'local_oksigeniamarandu'),
            new lang_string('settings:optinkeywords_desc', 'local_oksigeniamarandu'),
            \local_oksigeniamarandu\local\keywords::DEFAULT_OPTIN
        ));
        $settings->add(new admin_setting_configtext(
            'local_oksigeniamarandu/optoutkeywords',
            new lang_string('settings:optoutkeywords', 'local_oksigeniamarandu'),
            new lang_string('settings:optoutkeywords_desc', 'local_oksigeniamarandu'),
            \local_oksigeniamarandu\local\keywords::DEFAULT_OPTOUT
        ));

        // Only on a site with the family records: without them, nothing is said of them.
        if (class_exists('\local_oksigeniafamily\api')) {
            $settings->add(new admin_setting_heading(
                'local_oksigeniamarandu/familyheading',
                new lang_string('settings:family', 'local_oksigeniamarandu'),
                ''
            ));
            $settings->add(new admin_setting_configcheckbox(
                'local_oksigeniamarandu/usefamily',
                new lang_string('settings:usefamily', 'local_oksigeniamarandu'),
                new lang_string('settings:usefamily_desc', 'local_oksigeniamarandu'),
                1
            ));
        }
    }
    $ADMIN->add('local_oksigeniamarandu', $settings);

    $ADMIN->add('local_oksigeniamarandu', new admin_externalpage(
        'local_oksigeniamarandu_telegram',
        new lang_string('telegram:title', 'local_oksigeniamarandu'),
        new moodle_url('/local/oksigeniamarandu/telegram.php')
    ));

    $ADMIN->add('local_oksigeniamarandu', new admin_externalpage(
        'local_oksigeniamarandu_channel',
        new lang_string('channel:title', 'local_oksigeniamarandu'),
        new moodle_url('/local/oksigeniamarandu/channel.php')
    ));

    $ADMIN->add('local_oksigeniamarandu', new admin_externalpage(
        'local_oksigeniamarandu_notices',
        new lang_string('notices:title', 'local_oksigeniamarandu'),
        new moodle_url('/local/oksigeniamarandu/notices.php')
    ));

    $ADMIN->add('local_oksigeniamarandu', new admin_externalpage(
        'local_oksigeniamarandu_limits',
        new lang_string('limits:title', 'local_oksigeniamarandu'),
        new moodle_url('/local/oksigeniamarandu/limits.php')
    ));

    $ADMIN->add('local_oksigeniamarandu', new admin_externalpage(
        'local_oksigeniamarandu_mail',
        new lang_string('mail:title', 'local_oksigeniamarandu'),
        new moodle_url('/local/oksigeniamarandu/mail.php')
    ));

    $ADMIN->add('local_oksigeniamarandu', new admin_externalpage(
        'local_oksigeniamarandu_sent',
        new lang_string('sent:title', 'local_oksigeniamarandu'),
        new moodle_url('/local/oksigeniamarandu/sent.php')
    ));

    $ADMIN->add('local_oksigeniamarandu', new admin_externalpage(
        'local_oksigeniamarandu_knowledge',
        new lang_string('knowledge:title', 'local_oksigeniamarandu'),
        new moodle_url('/local/oksigeniamarandu/knowledge.php')
    ));

    $ADMIN->add('local_oksigeniamarandu', new admin_externalpage(
        'local_oksigeniamarandu_contacts',
        new lang_string('contacts', 'local_oksigeniamarandu'),
        new moodle_url('/local/oksigeniamarandu/contacts.php')
    ));
}
