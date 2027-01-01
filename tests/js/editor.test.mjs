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
 * Arranging a map: links, settings, undo, saving, and a colleague who saves the same map.
 *
 * @module     format_skilltree/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, key, load, modules, page, refusal, send, server, settle, texts, type} from './kit/moodle.mjs';
import {card, MAP, open, press, region} from './map.mjs';

const SAVE = 'format_skilltree_save_graph';
const RENAME = 'core_update_inplace_editable';
const saved = {saved: true, revision: 600, issues: []};

const edit = async() => {
    const root = await open(true);
    const {init} = await load('skilltree_editor');
    init(MAP);
    await settle();
    return root;
};
const select = async(root, id) => {
    card(root, id).click();
    await settle();
};
const field = (root, name) => root.querySelector(`[data-field="${name}"]`);
const links = ({edges}) => edges.map((edge) => `${edge.fromsectionid}-${edge.tosectionid} ${edge.edgetype}`);
const problem = (root) => region(root, 'problems').textContent;
const last = () => server.named(SAVE).at(-1).args;
const isdirty = (root) => !region(root, 'dirty').hidden;
const link = async(root, from, to) => {
    await press(root, 'port-out', `[data-sectionid="${from}"]`);
    await press(root, 'port-in', `[data-sectionid="${to}"]`);
};

test('every module loads', async() => {
    for (const name of modules()) {
        page();
        assert.ok(await load(name), name);
    }
});

test('a map that nobody changed is saved as it came, also a lowest grade of 0', async() => {
    const root = await edit();
    server.answers({[SAVE]: saved});
    await press(root, 'save');
    const {courseid, revision, nodes, edges} = last();
    assert.deepEqual([courseid, revision, edges], [2, 500, [{fromsectionid: 11, tosectionid: 12, edgetype: 'and', syncavailability: true}]]);
    assert.equal(nodes[1].masteryrule, '{"type":"grade","min":0}');
    assert.equal(server.named(RENAME).length, 0);
});

test('two clicks save once, and a name is sent as typed and only once', async() => {
    const root = await edit();
    server.answers({[SAVE]: saved, [RENAME]: {}});
    await select(root, 12);
    assert.equal(field(root, 'name').value, 'Loops & p<0.05');
    type(field(root, 'name'), 'Loops & n<30');
    const button = root.querySelector('[data-action="st-save"]');
    button.click();
    button.click();
    await settle();
    assert.equal(server.named(SAVE).length, 1);
    assert.deepEqual(server.named(RENAME).map(({args}) => [args.itemid, args.value]), [[12, 'Loops & n<30']]);
    assert.equal(isdirty(root), false);
    await press(root, 'save');
    assert.equal(server.named(RENAME).length, 1);
    assert.equal(last().revision, 600, 'the next saving starts from the own one');
});

for (const [state, code] of [['refused', 'request_noconnection'], ['garbage', 'request_noconnection'], ['loggedout', 'request_sessionended']]) {
    test(`server ${state}: the changes stay, and the same button saves them afterwards`, async() => {
        const root = await edit();
        await link(root, 12, 13);
        server.state = state;
        await press(root, 'save');
        assert.equal(problem(root), texts[code]);
        assert.equal(isdirty(root), true);
        server.state = 'ok';
        server.answers({[SAVE]: saved});
        await press(root, 'save');
        assert.deepEqual(links(last()), ['11-12 and', '12-13 and']);
        assert.equal(last().revision, 500);
        assert.equal(problem(root), '');
        assert.equal(isdirty(root), false);
    });
}

test('the map of a colleague is replaced only after a warning', async() => {
    const root = await edit();
    await link(root, 12, 13);
    server.answers({[SAVE]: ({revision}) => {
        if (revision !== null) {
            throw refusal('error:changed', texts['error:changed']);
        }
        return saved;
    }});
    await press(root, 'save');
    assert.equal(problem(root), texts['error:changed']);
    assert.equal(isdirty(root), true);
    await press(root, 'save');
    assert.equal(last().revision, null);
    assert.equal(problem(root), '');
    await press(root, 'save');
    assert.equal(last().revision, 600, 'the protection is back');
});

test('a change made while the server was saving is still unsaved', async() => {
    const root = await edit();
    let answer;
    server.answers({[SAVE]: () => new Promise((resolve) => {
        answer = resolve;
    })});
    await press(root, 'save');
    await link(root, 12, 13);
    answer(saved);
    await settle();
    assert.equal(isdirty(root), true);
});

test('links that would close a loop, repeat a link or lead to the skill itself are refused', async() => {
    const root = await edit();
    await link(root, 12, 13);
    await link(root, 13, 11);
    await link(root, 11, 12);
    server.answers({[SAVE]: saved});
    await press(root, 'save');
    assert.deepEqual(links(last()), ['11-12 and', '12-13 and']);
    await select(root, 11);
    assert.deepEqual([...region(root, 'add-from').options].map((option) => option.value), ['14'], 'skills behind this one are not offered');
});

test('a side-quest never locks the main path, and one Undo takes it back', async() => {
    const root = await edit();
    await link(root, 14, 13);
    await select(root, 11);
    field(root, 'sidequest').checked = true;
    send(field(root, 'sidequest'), 'change');
    server.answers({[SAVE]: saved});
    await press(root, 'save');
    assert.deepEqual(links(last()), ['11-12 recommended', '14-13 recommended']);
    await press(root, 'undo');
    await press(root, 'save');
    assert.deepEqual(links(last()), ['11-12 and', '14-13 recommended']);
    assert.equal(last().nodes[0].issidequest, false);
});

test('arrow keys move a skill in steps of the grid and never out of the map', async() => {
    const root = await edit();
    for (let i = 0; i < 4; i++) {
        key(card(root, 11), 'ArrowLeft');
    }
    key(card(root, 11), 'ArrowDown');
    server.answers({[SAVE]: saved});
    await press(root, 'save');
    assert.deepEqual([last().nodes[0].posx, last().nodes[0].posy], [0, 60]);
});

test('the panel shows the links of the skill chosen last, also when the texts come late', async() => {
    const root = await edit();
    const strings = stubsOfMoodle('core/str');
    const late = [];
    const getString = strings.getString;
    strings.getString = (name, ...more) => (name === 'removelink'
        ? new Promise((resolve) => late.push(() => resolve(getString(name, ...more)))) : getString(name, ...more));
    card(root, 12).click();
    await settle();
    card(root, 13).click();
    await settle();
    late.forEach((answer) => answer());
    await settle();
    strings.getString = getString;
    assert.equal(region(root, 'inspector-name').textContent, 'Files');
    assert.equal(region(root, 'links-in').querySelectorAll('button').length, 0);
});

test('a test-out needs an activity of the skill, and its lowest grade stays between 1 and 100', async() => {
    const root = await edit();
    await select(root, 13);
    assert.equal(field(root, 'testout').disabled, true);
    await select(root, 11);
    field(root, 'testout').checked = true;
    send(field(root, 'testout'), 'change');
    await settle();
    type(field(root, 'testoutmin'), '400');
    server.answers({[SAVE]: saved});
    await press(root, 'save');
    assert.deepEqual([last().nodes[0].testoutcmid, last().nodes[0].testoutmingrade], [7, 100]);
});

test('Tidy moves the skills and keeps the links, and a silent failure says why', async() => {
    const root = await edit();
    server.answers({format_skilltree_auto_layout: {treemode: 'dag', positions: [{sectionid: 11, posx: 300, posy: 200}, {sectionid: 99, posx: 0, posy: 0}]}});
    await press(root, 'tidy');
    assert.equal(card(root, 11).dataset.x, '300');
    server.state = 'refused';
    await press(root, 'tidy');
    assert.equal(problem(root), texts.request_noconnection);
    assert.equal(card(root, 11).dataset.x, '300');
});

test('an answer with findings lists them by name', async() => {
    const root = await edit();
    server.answers({[SAVE]: {...saved, issues: [{type: 'orphan', blocking: false, ids: [13], action: '', url: ''}]}});
    await press(root, 'save');
    assert.equal(region(root, 'issues').hidden, false);
    assert.match(region(root, 'issue-list').textContent, /Files/);
});

// An old browser setting of the select.
test('another layout is asked for as chosen', async() => {
    const root = await edit();
    const mode = region(root, 'layout-mode');
    mode.append(new window.Option('Radial', 'radial'));
    choose(mode, 'radial');
    server.answers({format_skilltree_auto_layout: {treemode: 'radial', positions: []}});
    await press(root, 'tidy');
    assert.equal(server.requests.at(-1).args.treemode, 'radial');
});
