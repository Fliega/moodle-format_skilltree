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
 * A skill map for the tests: Variables, Loops, Files and the side-quest Recursion.
 *
 * @module     format_skilltree/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {page, settle, template} from './kit/moodle.mjs';

/** Id of the map on the page. */
export const MAP = 'st-uniq1';

/**
 * One skill as the server describes it.
 *
 * @param {number} id Section id.
 * @param {string} name
 * @param {Object} more Values that differ.
 * @returns {Object}
 */
const skill = (id, name, more = {}) => ({
    sectionid: id, sectionnum: id - 10, name, x: (id - 11) * 260 + 40, y: 40, tier: 'core', icon: 'fa-circle-nodes', storedicon: '',
    colorhex: '', xppoints: 0, rule: 'completion', rulemin: 80, state: 'available', total: 1, done: 0, percent: 0, testoutcmid: 0,
    testoutmin: 0, activities: [], unlocks: [], prerequisites: [], missing: [], parents: '', children: '', url: '/section', ...more,
});

/**
 * Opens the map.
 *
 * @param {boolean} editing
 * @param {Object} more Values that differ.
 * @returns {Promise<HTMLElement>} The map.
 */
export const open = async(editing, more = {}) => {
    page(template('skilltree_canvas', {
        courseid: 2, editing, ismap: true, hasnodes: true, treemode: 'dag', skin: 'academic', width: 1100, height: 300,
        nodewidth: 200, nodeheight: 104,
        nodes: [
            skill(11, 'Variables', {children: '12'}), skill(12, 'Loops & p<0.05', {parents: '11', rule: 'grade', rulemin: 0}),
            skill(13, 'Files'), skill(14, 'Recursion', {issidequest: true}),
        ],
        edges: [{from: 11, to: 12, type: 'and', sync: 1, path: 'M0 0', typelabel: 'All'}],
        editor: {
            syncdefault: true, canoverride: true, canaddskill: true, syllabus: true, testouts: '{"11":[{"cmid":7,"name":"Quick test","graded":true}]}',
            revision: 500, userid: 3, maxtext: 8000, modes: [{value: 'dag', label: 'Tree', selected: true}],
            tiers: ['foundation', 'core', 'elective', 'capstone'].map((value) => ({value, label: value})),
            colours: [{value: '#15803d', label: 'Green'}], icons: [],
        },
        ...more,
    }));
    // The browser of the tests draws nothing, so these have no meaning in it.
    window.matchMedia = () => ({matches: true});
    window.HTMLElement.prototype.scrollIntoView = () => undefined;
    window.HTMLElement.prototype.setPointerCapture = () => undefined;
    window.HTMLElement.prototype.releasePointerCapture = () => undefined;
    await settle();
    return document.getElementById(MAP);
};

/**
 * Part of the map.
 *
 * @param {HTMLElement} root
 * @param {string} name
 * @returns {HTMLElement}
 */
export const region = (root, name) => root.querySelector(`[data-region="st-${name}"]`);

/**
 * The card of a skill.
 *
 * @param {HTMLElement} root
 * @param {number} id Section id.
 * @returns {HTMLElement}
 */
export const card = (root, id) => root.querySelector(`[data-region="st-node"][data-sectionid="${id}"]`);

/**
 * Clicks on a button and waits for what follows.
 *
 * @param {HTMLElement} root
 * @param {string} action
 * @param {string} more Selector that picks one of several.
 */
export const press = async(root, action, more = '') => {
    root.querySelector(`[data-action="st-${action}"]${more}`).click();
    await settle();
};
