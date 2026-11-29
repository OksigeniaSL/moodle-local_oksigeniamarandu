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
 * What the Moodle app (and Aty) runs when it starts: the link of a notice of the conversations of the team opens the page
 * of the conversations inside the app, with the session started, instead of the site in a browser.
 *
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
const that = this;

class MaranduChatLinks extends that.CoreContentLinksHandlerBase {
    constructor() {
        super();
        this.name = 'local_oksigeniamarandu_chat';
        this.pattern = /\/local\/oksigeniamarandu\/chat\.php/;
    }

    getActions(siteIds, url) {
        // The app hands the address relative to the site («/local/…/chat.php?c=4»): made whole again with the site's,
        // which may live in a folder.
        return [{
            action: async(siteId) => {
                const site = await that.CoreSitesProvider.getSite(siteId);
                const whole = /^https?:\/\//i.test(url) ? url
                    : site.getURL().replace(/\/+$/, '') + '/' + url.replace(/^\/+/, '');
                await site.openInAppWithAutoLogin(whole);
            },
        }];
    }
}

that.CoreContentLinksDelegate.registerHandler(new MaranduChatLinks());
