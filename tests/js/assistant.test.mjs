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
 * The dialogues of the editor: a proposed map, a new skill and the syllabus.
 *
 * @module     format_skilltree/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, seen, server, settle, stub, texts, type} from './kit/moodle.mjs';
import {card, MAP, open, press, region} from './map.mjs';

const CREATE = 'format_skilltree_create_skills';
const SAVE = 'format_skilltree_save_graph';
const MODEL = 'format_skilltree_ai_generate_graph';

const edit = async() => {
    const root = await open(true);
    stub('core_ai/policy', {default: {getPolicyStatus: async() => true}});
    const {init} = await load('skilltree_editor');
    init(MAP);
    await settle();
    return root;
};
const dialogue = () => seen.modals.at(-1);
const inside = (selector) => dialogue().getBody()[0].querySelector(selector);
const send = async() => {
    dialogue().press('save');
    await settle();
};

test('two clicks open one dialogue', async() => {
    const root = await edit();
    const button = root.querySelector('[data-action="st-add-skill"]');
    button.click();
    button.click();
    await settle();
    assert.equal(seen.modals.length, 1);
    dialogue().hide();
    await press(root, 'add-skill');
    assert.equal(seen.modals.length, 2);
});

test('a new skill needs a name, which stays when it cannot be sent', async() => {
    const root = await edit();
    await press(root, 'add-skill');
    await send();
    assert.equal(server.requests.length, 0);
    type(inside('[name="name"]'), 'A & B, p<0.05');
    for (const [state, code] of [['refused', 'request_noconnection'], ['loggedout', 'request_sessionended']]) {
        server.state = state;
        await send();
        assert.equal(inside('[data-region="request-error"]').textContent, texts[code]);
        assert.equal(inside('[name="name"]').value, 'A & B, p<0.05');
    }
    server.state = 'ok';
    server.answers({[CREATE]: {sectionids: [15]}});
    dialogue().press('save');
    dialogue().press('save');
    await settle();
    assert.deepEqual(server.named(CREATE).at(-1).args.skills, [{name: 'A & B, p<0.05'}]);
});

test('no skill is added while the unsaved map cannot be saved', async() => {
    const root = await edit();
    await press(root, 'port-out', '[data-sectionid="12"]');
    await press(root, 'port-in', '[data-sectionid="13"]');
    await press(root, 'add-skill');
    type(inside('[name="name"]'), 'Sorting');
    server.state = 'refused';
    await send();
    assert.equal(server.named(SAVE).length, 1);
    assert.equal(server.named(CREATE).length, 0);
    assert.equal(region(root, 'problems').textContent, texts.request_noconnection);
    assert.equal(inside('[name="name"]').value, 'Sorting');
});

test('a proposed map replaces the links, is not saved, and one Undo brings the old map back', async() => {
    const root = await edit();
    await press(root, 'autobuild');
    server.answers({format_skilltree_autobuild_graph: {
        nodes: [{sectionid: 11, posx: 600, posy: 400, nodetier: 'foundation', issidequest: false}, {sectionid: 77, posx: 0, posy: 0}],
        edges: [{fromsectionid: 11, tosectionid: 13, edgetype: 'and', syncavailability: true}, {fromsectionid: 11, tosectionid: 77, edgetype: 'and', syncavailability: true}],
        used: 2, leftout: [14],
    }});
    await send();
    const drawn = () => [...root.querySelectorAll('path.st-edge')].map((path) => `${path.dataset.from}-${path.dataset.to}`);
    assert.deepEqual(drawn(), ['11-13']);
    assert.equal(card(root, 11).dataset.x, '600');
    assert.equal(server.named(SAVE).length, 0);
    assert.equal(region(root, 'dirty').hidden, false);
    await press(root, 'undo');
    assert.deepEqual(drawn(), ['11-12']);
    assert.equal(card(root, 11).dataset.x, '40');
});

test('a syllabus stays when the model does not answer, and its proposal is shown as text', async() => {
    const root = await edit();
    await press(root, 'syllabus');
    type(inside('[name="syllabus"]'), 'Week 1: p<0.05');
    server.state = 'refused';
    await send();
    assert.equal(region(dialogue().getBody()[0], 'syllabus-status').textContent, texts.request_noconnection);
    assert.equal(inside('[name="syllabus"]').value, 'Week 1: p<0.05');
    server.state = 'ok';
    const proposed = (sectionid, name) => ({sectionid, name, summary: '', nodetier: 'core', issidequest: false});
    server.answers({[MODEL]: {
        skills: [proposed(11, '<img src=x onerror=alert(1)>'), proposed(13, 'Files')], links: [{from: 0, to: 1, edgetype: 'and'}],
        positions: [{index: 0, posx: 40, posy: 40}, {index: 1, posx: 300, posy: 40}],
    }});
    await send();
    assert.equal(server.named(MODEL).at(-1).args.syllabustext, 'Week 1: p<0.05');
    assert.equal(seen.modals.length, 2);
    assert.match(dialogue().getBody()[0].textContent, /<img src=x/);
    assert.equal(inside('img'), null);
});
