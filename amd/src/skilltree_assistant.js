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
 * Dialogs of the skill map editor: a map from the course structure, a map from a syllabus, and new skills.
 *
 * @module     format_skilltree/skilltree_assistant
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import CustomEvents from 'core/custom_interaction_events';
import ModalEvents from 'core/modal_events';
import ModalSaveCancel from 'core/modal_save_cancel';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString} from 'core/str';
import {renderForPromise} from 'core/templates';

/** @type {number} Skills per row under the map. */
const PER_ROW = 5;

/** @type {number} Distance between the skills under the map. */
const STEP = 40;

/**
 * Calls one web service.
 *
 * @param {string} methodname Name of the service.
 * @param {Object} args Arguments.
 * @returns {Promise}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}])[0]);

/**
 * Opens a dialog with a form.
 *
 * @param {string} title Language string of the title.
 * @param {string} template Template of the body.
 * @param {Object} context Template context.
 * @param {string} button Language string of the button.
 * @param {Function} submit Gets the body element and the dialog; the dialog closes unless it returns false.
 * @returns {Promise<Object>} The dialog.
 */
const openForm = async(title, template, context, button, submit) => {
    const uniqid = `f${Date.now()}`;
    const {html} = await renderForPromise(`format_skilltree/${template}`, {uniqid, ...context});
    const modal = await ModalSaveCancel.create({
        title: await getString(title, 'format_skilltree'),
        body: html,
        buttons: {save: await getString(button, 'format_skilltree')},
        removeOnClose: true,
        show: true,
    });
    modal.getRoot().on(ModalEvents.save, (e) => {
        e.preventDefault();
        const pending = new Pending('format_skilltree/assistant:submit');
        modal.setButtonDisabled('save', true);
        Promise.resolve(submit(modal.getBody()[0], modal))
            .then((done) => (done === false ? modal.setButtonDisabled('save', false) : modal.destroy()))
            .catch((error) => {
                modal.setButtonDisabled('save', false);
                return Notification.exception(error);
            })
            .finally(() => pending.resolve());
    });
    return modal;
};

/**
 * Places the skills that a proposal does not mention in rows under it.
 *
 * @param {Object} editor The editor.
 * @param {Object[]} nodes Proposed skills with id, x and y.
 * @returns {Object[]} The other skills with their new positions.
 */
const parkOthers = (editor, nodes) => {
    const used = new Set(nodes.map((node) => node.id));
    const bottom = Math.max(...nodes.map((node) => node.y)) + editor.viewer.nodeHeight + 2 * STEP;
    return [...editor.nodes.keys()].filter((id) => !used.has(id)).map((id, i) => ({
        id,
        x: STEP + (i % PER_ROW) * (editor.viewer.nodeWidth + STEP),
        y: bottom + Math.floor(i / PER_ROW) * (editor.viewer.nodeHeight + STEP),
    }));
};

/**
 * Proposes a map from the sections and restrictions of the course.
 *
 * @param {Object} editor The editor.
 * @returns {Promise}
 */
export const autobuild = (editor) => {
    const hasprogress = editor.root.dataset.hasprogress === '1';
    const context = {links: editor.edges.length, hasprogress, lock: editor.syncDefault && !hasprogress};
    return openForm('autobuild', 'autobuild_form', context, 'autobuild_button', async(body) => {
        const result = await call('format_skilltree_autobuild_graph', {
            courseid: editor.courseid,
            includeempty: body.querySelector('[name="includeempty"]').checked,
            enforce: body.querySelector('[name="enforce"]:checked').value === '1',
            treemode: editor.root.querySelector('[data-region="st-layout-mode"]').value,
        });
        await editor.propose(result.nodes.map((node) => ({
            id: String(node.sectionid),
            x: node.posx,
            y: node.posy,
            tier: node.nodetier,
            sidequest: node.issidequest,
        })), result.edges.map((edge) => ({
            from: String(edge.fromsectionid),
            to: String(edge.tosectionid),
            type: edge.edgetype,
            sync: edge.syncavailability,
        })));
        const key = result.leftout.length ? 'guide_proposed_leftout' : 'guide_proposed';
        editor.guide(key, {used: result.used, leftout: result.leftout.length});
    });
};

/**
 * Adds skills on the server and shows them. Unsaved changes are saved first, since the page is loaded again.
 *
 * @param {Object} editor The editor.
 * @param {Object[]} skills New skills.
 * @param {Object[]} links Links between them.
 * @returns {Promise<boolean>} Whether they were added.
 */
const createSkills = async(editor, skills, links) => {
    if (editor.dirty && !await editor.save()) {
        return false;
    }
    await call('format_skilltree_create_skills', {courseid: editor.courseid, skills, links});
    window.location.reload();
    return true;
};

/**
 * Adds one skill with its section.
 *
 * @param {Object} editor The editor.
 */
export const addSkill = async(editor) => {
    const modal = await openForm('addskill', 'addskill_form', {dirty: editor.dirty}, 'addskill', (body) => {
        const input = body.querySelector('[name="name"]');
        const name = input.value.trim();
        if (!name) {
            input.focus();
            return false;
        }
        return createSkills(editor, [{name}], []);
    });
    modal.getBody()[0].querySelector('[name="name"]').focus();
};

/**
 * Shows the proposal made from a syllabus, to be checked before anything changes.
 *
 * @param {Object} editor The editor.
 * @param {Object} result Answer of the service.
 * @param {boolean} isnew Whether new sections are proposed.
 * @returns {Promise}
 */
const preview = async(editor, result, isnew) => {
    const tiers = {};
    for (const tier of new Set(result.skills.map((skill) => skill.nodetier))) {
        tiers[tier] = await getString(`tier_${tier}`, 'format_skilltree');
    }
    const skills = result.skills.map((skill, i) => ({
        ...skill,
        tierlabel: tiers[skill.nodetier],
        requires: result.links.filter((link) => link.to === i).map((link) => result.skills[link.from].name).join(', '),
    }));
    const at = Object.fromEntries(result.positions.map((position) => [position.index, position]));
    return openForm('syllabus_proposal', 'syllabus_preview', {isnew, skills, dirty: isnew && editor.dirty},
        isnew ? 'syllabus_addsections' : 'syllabus_use', async() => {
            if (isnew) {
                return createSkills(editor, result.skills.map(({name, summary, nodetier, issidequest}, i) => (
                    {name, summary, nodetier, issidequest, posx: at[i].posx, posy: at[i].posy}
                )), result.links);
            }
            const nodes = result.skills.map((skill, i) => ({
                id: String(skill.sectionid),
                x: at[i].posx,
                y: at[i].posy,
                tier: skill.nodetier,
                sidequest: skill.issidequest,
            }));
            const lock = editor.syncDefault && editor.root.dataset.hasprogress !== '1';
            await editor.propose([...nodes, ...parkOthers(editor, nodes)], result.links.map((link) => ({
                from: String(result.skills[link.from].sectionid),
                to: String(result.skills[link.to].sectionid),
                type: lock ? link.edgetype : 'recommended',
                sync: lock && link.edgetype !== 'recommended',
            })));
            editor.guide('guide_proposed', {used: nodes.length});
            return true;
        });
};

/**
 * Asks for a syllabus and turns it into a proposal.
 *
 * @param {Object} editor The editor.
 * @returns {Promise}
 */
const askSyllabus = (editor) => {
    const data = editor.root.dataset;
    const context = {
        maxtext: data.maxtext,
        hassections: editor.nodes.size > 0,
        canaddskill: !!editor.root.querySelector('[data-action="st-add-skill"]'),
    };
    return openForm('syllabus', 'syllabus_form', context, 'syllabus_button', async(body) => {
        const input = body.querySelector('[name="syllabus"]');
        const mode = body.querySelector('[name="mode"]:checked').value;
        if (!input.value.trim()) {
            input.focus();
            return false;
        }
        const status = body.querySelector('[data-region="st-syllabus-status"]');
        status.textContent = await getString('syllabus_wait', 'format_skilltree');
        let result = null;
        try {
            result = await call('format_skilltree_ai_generate_graph', {
                courseid: editor.courseid,
                syllabustext: input.value,
                mode,
            });
        } catch (error) {
            // The text stays in the dialog, so that nothing has to be pasted twice.
            status.textContent = error.message;
            return false;
        }
        await preview(editor, result, mode === 'new_sections');
        return true;
    });
};

/**
 * Opens the syllabus helper, after the policy of Moodle for AI tools was accepted.
 *
 * @param {Object} editor The editor.
 * @returns {Promise}
 */
export const syllabus = async(editor) => {
    // Loaded here and not above, because only sites with an AI provider need them.
    const Policy = (await import('core_ai/policy')).default;
    const PolicyModal = (await import('core_ai/policymodal')).default;
    if (await Policy.getPolicyStatus(parseInt(editor.root.dataset.userid, 10))) {
        return askSyllabus(editor);
    }
    const modal = await PolicyModal.create();
    // The handler of the dialog runs first and stores the answer.
    modal.getModal().on(CustomEvents.events.activate, modal.getActionSelector('save'), () => {
        askSyllabus(editor).catch(Notification.exception);
    });
    return modal;
};
