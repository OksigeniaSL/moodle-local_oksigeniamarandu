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
 * The ballot of a vote of a group: reads the key of the link after the # (the browser never sends it to the web server),
 * asks the page for the vote, shows the options and casts the one chosen, once. Plain script: it runs in the browser of
 * the mobile, without Moodle's modules.
 *
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
(function() {
    'use strict';
    var root = document.querySelector('[data-mrd-vote]');
    if (!root) {
        return;
    }
    var key = (window.location.hash || '').replace(/^#/, '');
    var chosen = -1;
    var options = [];
    var castButton = root.querySelector('[data-cast]');

    /**
     * Shows one screen and hides the others.
     *
     * @param {string} name The screen.
     */
    function show(name) {
        var screens = root.querySelectorAll('[data-screen]');
        for (var i = 0; i < screens.length; i++) {
            screens[i].hidden = screens[i].getAttribute('data-screen') !== name;
        }
    }

    /**
     * A field of the page.
     *
     * @param {string} name Its name.
     * @return {Element}
     */
    function field(name) {
        return root.querySelector('[data-field="' + name + '"]');
    }

    /**
     * Asks the page, with a POST.
     *
     * @param {Object} data What it sends.
     * @param {Function} done Called with the answer, or with null if there was none.
     */
    function ask(data, done) {
        var xhr = new XMLHttpRequest();
        var body = [];
        for (var name in data) {
            if (Object.prototype.hasOwnProperty.call(data, name)) {
                body.push(encodeURIComponent(name) + '=' + encodeURIComponent(data[name]));
            }
        }
        xhr.open('POST', root.getAttribute('data-action'));
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.timeout = 20000;
        xhr.onload = function() {
            var answer = null;
            try {
                answer = xhr.status === 200 ? JSON.parse(xhr.responseText) : null;
            } catch (e) {
                answer = null;
            }
            done(answer);
        };
        xhr.onerror = xhr.ontimeout = function() {
            done(null);
        };
        xhr.send(body.join('&'));
    }

    /**
     * Puts the words of the button: the option chosen, or nothing yet.
     */
    function label() {
        castButton.disabled = chosen < 0;
        castButton.textContent = chosen < 0 ? root.getAttribute('data-choose')
            : root.getAttribute('data-confirm').replace('%s', options[chosen]);
    }

    /**
     * The screen of a vote already cast.
     *
     * @param {string} question The question.
     * @param {boolean} before Whether it was cast another time.
     */
    function done(question, before) {
        field('donequestion').textContent = question;
        if (before) {
            field('donetitle').textContent = root.getAttribute('data-already');
        }
        show('done');
    }

    /**
     * Draws the vote.
     *
     * @param {Object} vote What the page gave.
     */
    function draw(vote) {
        options = vote.options || [];
        field('group').textContent = vote.group;
        field('question').textContent = vote.question;
        field('closes').textContent = root.getAttribute('data-closes').replace('%s', vote.closes);
        var list = field('options');
        list.textContent = '';
        options.forEach(function(text, i) {
            var item = document.createElement('label');
            item.className = 'mrd-vote-option';
            var input = document.createElement('input');
            input.type = 'radio';
            input.name = 'mrd-vote-choice';
            input.value = String(i);
            input.addEventListener('change', function() {
                chosen = i;
                label();
            });
            var span = document.createElement('span');
            span.textContent = text;
            item.appendChild(input);
            item.appendChild(span);
            list.appendChild(item);
        });
        label();
        show('ballot');
    }

    /**
     * Draws the totals of a closed vote.
     *
     * @param {Object} vote What the page gave.
     */
    function result(vote) {
        field('rgroup').textContent = vote.group;
        field('rquestion').textContent = vote.question;
        field('rparticipation').textContent = vote.participation;
        field('rclosedat').textContent = vote.closedat;
        var list = field('rows');
        list.textContent = '';
        (vote.rows || []).forEach(function(row) {
            var item = document.createElement('div');
            var label = document.createElement('dt');
            label.textContent = row.label;
            var value = document.createElement('dd');
            var bar = document.createElement('span');
            bar.className = 'mrd-vote-bar';
            bar.style.width = row.width + '%';
            var count = document.createElement('strong');
            count.textContent = String(row.n);
            value.appendChild(bar);
            value.appendChild(count);
            item.appendChild(label);
            item.appendChild(value);
            list.appendChild(item);
        });
        show('closed');
    }

    castButton.addEventListener('click', function() {
        if (chosen < 0 || castButton.getAttribute('aria-busy') === 'true') {
            return;
        }
        castButton.setAttribute('aria-busy', 'true');
        castButton.disabled = true;
        castButton.textContent = root.getAttribute('data-sending');
        field('error').hidden = true;
        ask({action: 'cast', k: key, choice: chosen}, function(answer) {
            castButton.removeAttribute('aria-busy');
            var question = field('question').textContent;
            if (answer && (answer.state === 'ok' || answer.state === 'already')) {
                done(question, answer.state === 'already');
            } else if (answer && answer.state === 'closed') {
                // It closed while the person chose: what it shows now.
                open(0);
            } else {
                field('error').hidden = false;
                label();
            }
        });
    });

    if (!/^[A-Za-z0-9_-]{16,64}$/.test(key)) {
        show('gone');
        return;
    }
    /**
     * Opens the vote of the link; once more after a moment if the network failed.
     *
     * @param {number} tries How many times it tried.
     */
    function open(tries) {
        ask({action: 'view', k: key}, function(answer) {
            if (!answer && tries < 2) {
                window.setTimeout(function() {
                    open(tries + 1);
                }, 2500);
            } else if (answer && answer.state === 'closed') {
                result(answer);
            } else if (answer && answer.state === 'closing') {
                show('closing');
            } else if (!answer || answer.state !== 'open') {
                show('gone');
            } else if (answer.voted) {
                done(answer.question, true);
            } else {
                draw(answer);
            }
        });
    }
    open(0);
    // Another link opened in the same tab changes only what follows the #: the page starts again with it.
    window.addEventListener('hashchange', function() {
        window.location.reload();
    });
})();
