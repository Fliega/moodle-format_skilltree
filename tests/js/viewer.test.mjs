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
 * The map as a learner uses it.
 *
 * @module     format_skilltree/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {key, load, seen, server, settle, type} from './kit/moodle.mjs';
import {card, MAP, open, press, region} from './map.mjs';

const PREFERENCE = 'core_user_update_user_preferences';

const view = async() => {
    const root = await open(false);
    const {init} = await load('skilltree_viewer');
    init(MAP);
    await settle();
    return root;
};

test('the chosen view is remembered', async() => {
    const root = await view();
    server.answers({[PREFERENCE]: {saved: [], warnings: []}});
    await press(root, 'view', '[data-view="list"]');
    assert.equal(region(root, 'map').hidden, true);
    assert.equal(region(root, 'list').hidden, false);
    assert.deepEqual(server.named(PREFERENCE)[0].args.preferences, [{type: 'format_skilltree_view', value: 'list'}]);
});

for (const state of ['refused', 'loggedout', 'down']) {
    test(`server ${state}: the view changes all the same, and nobody is sent away`, async() => {
        const root = await view();
        server.state = state;
        await press(root, 'view', '[data-view="list"]');
        assert.equal(region(root, 'list').hidden, false);
        assert.deepEqual([seen.exceptions, seen.signin], [[], []]);
    });
}

test('a skill opens with its details, Escape closes it and brings the focus back', async() => {
    const root = await view();
    card(root, 12).click();
    assert.equal(region(root, 'drawer').hidden, false);
    assert.match(region(root, 'drawer-body').textContent, /Loops & p<0\.05/);
    key(region(root, 'drawer'), 'Escape');
    assert.equal(region(root, 'drawer').hidden, true);
    assert.ok(document.activeElement === card(root, 12));
});

test('arrow keys follow the links, and the end of a path is no error', async() => {
    const root = await view();
    card(root, 11).focus();
    key(card(root, 11), 'ArrowRight');
    assert.ok(document.activeElement === card(root, 12));
    key(card(root, 12), 'ArrowRight');
    assert.ok(document.activeElement === card(root, 12));
    key(card(root, 12), 'ArrowLeft');
    assert.ok(document.activeElement === card(root, 11));
});

test('the search marks matching names, signs included', async() => {
    const root = await view();
    type(region(root, 'search'), 'P<0');
    const found = () => [...root.querySelectorAll('.is-match')].map((node) => node.dataset.sectionid);
    assert.deepEqual(found(), ['12']);
    type(region(root, 'search'), 'nothing like this');
    assert.deepEqual(found(), []);
    type(region(root, 'search'), '');
    assert.equal(root.classList.contains('st-searching'), false);
});

test('an address with a section opens it, one without a skill changes nothing', async() => {
    const root = await view();
    window.location.hash = '#section-3';
    window.dispatchEvent(new window.Event('hashchange'));
    assert.match(region(root, 'drawer-body').textContent, /Files/);
    await press(root, 'close');
    window.location.hash = '#section-44';
    window.dispatchEvent(new window.Event('hashchange'));
    assert.equal(region(root, 'drawer').hidden, true);
});
