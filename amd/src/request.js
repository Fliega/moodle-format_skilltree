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
 * Requests to the server that never leave the page.
 *
 * When the session has ended, core/ajax opens the login page, and every change to the map that was not saved is lost. Here the
 * request fails with a sentence for people, and the page keeps what it shows.
 *
 * @module     format_skilltree/request
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import {getStrings} from 'core/str';

/** @type {number} Longest wait for a reply, in milliseconds. */
const TIMEOUT = 60000;

/** @type {number} Longest wait for a language model, and for many new sections. */
export const LONG_TIMEOUT = 300000;

/** @type {string[]} Codes of Moodle for a session that has ended or been replaced. */
const SESSION = ['servicerequireslogin', 'invalidsesskey', 'requireloginerror'];

/** @type {string[]} Texts for a request without a usable answer. They are also the codes of these errors. */
const KEYS = ['request_noconnection', 'request_sessionended', 'request_timeout'];

let texts = {};

/**
 * Load the messages. They have to be there before the connection is lost.
 *
 * @returns {Promise<void>}
 */
export const prepare = async() => {
    try {
        const values = await getStrings(KEYS.map((key) => ({key, component: 'format_skilltree'})));
        texts = Object.fromEntries(KEYS.map((key, index) => [key, values[index]]));
    } catch (error) {
        // The page works without them, and the next one tries again.
        window.console.warn(error);
    }
};

/**
 * Error with one of the codes of KEYS.
 *
 * @param {string} code
 * @returns {Error}
 */
const failure = (code) => Object.assign(new Error(texts[code] ?? code), {errorcode: code});

/**
 * Show why a request has failed, inside of the part of the page it belongs to. An earlier message is replaced.
 *
 * @param {HTMLElement} holder
 * @param {Error} error
 */
export const tell = (holder, error) => {
    clear(holder);
    const notice = document.createElement('div');
    notice.className = 'alert alert-danger small mt-2 mb-0';
    notice.dataset.region = 'request-error';
    notice.setAttribute('role', 'alert');
    notice.textContent = error.message || texts.request_noconnection;
    holder.append(notice);
};

/**
 * Take the message about a failed request away.
 *
 * @param {HTMLElement} holder
 */
export const clear = (holder) => holder.querySelector('[data-region="request-error"]')?.remove();

/**
 * Fetch an address and read the reply, but not for ever.
 *
 * @param {string} url
 * @param {Object} options
 * @param {number} timeout Milliseconds.
 * @param {Function} read Reads the body. Its time counts as well.
 * @returns {Promise<*>}
 */
const load = async(url, options, timeout, read) => {
    const abort = new AbortController();
    let late = false;
    const timer = setTimeout(() => {
        late = true;
        abort.abort();
    }, timeout);
    try {
        return await read(await fetch(url, {...options, signal: abort.signal}));
    } catch (error) {
        throw failure(late ? 'request_timeout' : 'request_noconnection');
    } finally {
        clearTimeout(timer);
    }
};

/**
 * Take over the session key after a login in another tab.
 *
 * It counts only when the same person has logged in: on a shared computer nothing may be sent in the name of the next one.
 *
 * @param {string} used Key of the request that has failed.
 * @returns {Promise<boolean>} Whether there is a new key.
 */
const renewKey = async(used) => {
    if (Config.sesskey !== used) {
        // Another request failed at the same moment and was quicker.
        return true;
    }
    try {
        const page = await load(window.location.href, {}, TIMEOUT, (response) => response.text());
        const key = page.match(/"sesskey":"(\w+)"/)?.[1];
        const user = page.match(/"userId":(\d+)/)?.[1];
        if (!key || key === used || Number(user) !== Number(Config.userId)) {
            return false;
        }
        Config.sesskey = key;
        return true;
    } catch (error) {
        return false;
    }
};

/**
 * Send one request.
 *
 * @param {string} methodname
 * @param {Object} args
 * @param {number} timeout
 * @returns {Promise<Object>}
 */
const send = async(methodname, args, timeout) => {
    const reply = await load(`${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify([{index: 0, methodname, args}]),
    }, timeout, (response) => response.json());
    const result = Array.isArray(reply) ? reply[0] : reply;
    const problem = result?.exception ?? (result?.errorcode ? result : null);
    if (problem) {
        throw Object.assign(new Error(problem.message ?? problem.error), {errorcode: problem.errorcode});
    }
    if (!result || !('data' in result)) {
        throw failure('request_noconnection');
    }
    return result.data;
};

/**
 * Call a web service of the skill map. Every failure rejects the promise with a message for people.
 *
 * @param {string} methodname Web service name.
 * @param {Object} args Its parameters.
 * @param {number} [timeout] Longest wait in milliseconds.
 * @returns {Promise<Object>}
 */
export const request = async(methodname, args, timeout = TIMEOUT) => {
    const used = Config.sesskey;
    try {
        return await send(methodname, args, timeout);
    } catch (error) {
        if (!SESSION.includes(error.errorcode)) {
            throw error;
        }
        if (!await renewKey(used)) {
            throw failure('request_sessionended');
        }
        return send(methodname, args, timeout);
    }
};
