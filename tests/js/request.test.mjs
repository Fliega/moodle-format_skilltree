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
 * Requests while the server is away, slow or broken, and after the login has ended.
 *
 * @module     format_skilltree/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, mock, test} from 'node:test';
import {load, modules, page, refusal, seen, server, settle, texts} from './kit/moodle.mjs';

const SERVICE = 'format_skilltree_save_graph';

const start = async() => {
    page();
    const own = await load('request');
    await own.prepare();
    return own;
};

afterEach(() => mock.timers.reset());

test('every module loads', async() => {
    for (const name of modules()) {
        page();
        assert.ok(await load(name), name);
    }
});

for (const [state, code] of [
    ['refused', 'request_noconnection'], ['down', 'request_noconnection'], ['garbage', 'request_noconnection'], ['loggedout', 'request_sessionended'],
]) {
    test(`server ${state}: a sentence for people, and the page stays`, async() => {
        const {request} = await start();
        server.state = state;
        await assert.rejects(request(SERVICE, {}), {errorcode: code, message: texts[code]});
        assert.deepEqual([seen.signin, seen.went], [[], []]);
    });
}

test('a silent server is given up after a minute, a language model after five', async() => {
    const {request, LONG_TIMEOUT} = await start();
    mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    const ended = [];
    const ask = (name, ...limit) => request(SERVICE, {}, ...limit).catch((error) => ended.push([name, error.errorcode]));
    const both = [ask('map'), ask('model', LONG_TIMEOUT)];
    await settle();
    mock.timers.tick(59999);
    await settle();
    assert.deepEqual(ended, []);
    mock.timers.tick(1);
    await settle();
    assert.deepEqual(ended, [['map', 'request_timeout']]);
    mock.timers.tick(240000);
    await Promise.all(both);
    assert.deepEqual(ended[1], ['model', 'request_timeout']);
});

test('two requests that fail at the same moment after a new login both go through with the new key', async() => {
    const {request} = await start();
    const config = stubsOfMoodle('core/config');
    const old = config.sesskey;
    server.answers({
        [SERVICE]: ({courseid}) => {
            if (config.sesskey === old) {
                throw refusal('invalidsesskey');
            }
            return {courseid};
        },
        'page.php': 'M.cfg = {"sesskey":"fresh","userId":3}',
    });
    assert.deepEqual(await Promise.all([request(SERVICE, {courseid: 1}), request(SERVICE, {courseid: 2})]), [{courseid: 1}, {courseid: 2}]);
});

test('nothing is sent in the name of the next person at the same computer', async() => {
    const {request} = await start();
    server.answers({[SERVICE]: refusal('invalidsesskey'), 'page.php': 'M.cfg = {"sesskey":"fresh","userId":44}'});
    await assert.rejects(request(SERVICE, {}), {errorcode: 'request_sessionended'});
    assert.equal(server.named(SERVICE).length, 1);
});
