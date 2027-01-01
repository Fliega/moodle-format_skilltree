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
 * Skill map editor: drag skills on a snapping grid, wire prerequisite links, edit skill settings,
 * tidy the layout and save.
 *
 * @module     format_skilltree/skilltree_editor
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';
import {render as renderTemplate} from 'core/templates';
import {clear, prepare, request, tell} from 'format_skilltree/request';
import {init as initViewer, edgeMidpoint, edgePath, edgePoints, reducedMotion} from 'format_skilltree/skilltree_viewer';

/** @type {number} Grid size in pixels. */
const GRID = 20;

/** @type {number} Margin kept around the outermost skills. */
const MARGIN = 40;

/** @type {number} Steps that can be undone. */
const MAX_UNDO = 50;

/** @type {number} Skill names listed in one finding, as in \format_skilltree\output\skillmap. */
const NAMES_PER_ISSUE = 5;

/** @type {string[]} Settings of a skill that Undo brings back. */
const FIELDS = ['x', 'y', 'name', 'tier', 'icon', 'color', 'xp', 'rule', 'rulemin', 'sidequest', 'testout', 'testoutmin'];

/** @type {Object<string, string>} Default icon of each tier, as in \format_skilltree\output\skillmap::TIER_ICONS. */
const TIER_ICONS = {
    foundation: 'fa-layer-group',
    core: 'fa-circle-nodes',
    elective: 'fa-code-branch',
    capstone: 'fa-trophy',
};

/** @type {Object<string, string>} Language string of the short link label of each type. */
const TYPE_LABELS = {
    and: 'edgeshort_and',
    or: 'edgeshort_or',
    recommended: 'edgeshort_recommended',
};

/**
 * Rounds a coordinate to the grid.
 *
 * @param {number} value Coordinate.
 * @returns {number}
 */
const snap = (value) => Math.max(0, Math.round(value / GRID) * GRID);

/**
 * Whole number from the page. Zero is a value of its own, for example the lowest grade of a rule.
 *
 * @param {string} value Text of the attribute.
 * @param {number} missing Number to use when there is none.
 * @returns {number}
 */
const whole = (value, missing) => {
    const number = parseInt(value, 10);
    return Number.isNaN(number) ? missing : number;
};

/**
 * The editor of one skill map.
 */
class Editor {
    /**
     * Constructor.
     *
     * @param {Object} viewer The viewer of the same map.
     */
    constructor(viewer) {
        this.viewer = viewer;
        this.root = viewer.root;
        this.courseid = parseInt(this.root.dataset.courseid, 10);
        this.svg = this.root.querySelector('[data-region="st-edges"]');
        this.labels = this.root.querySelector('[data-region="st-edge-labels"]');
        this.inspector = this.root.querySelector('[data-region="st-inspector"]');
        this.marker = this.svg ? this.svg.querySelector('marker').id : '';
        this.syncDefault = this.inspector ? this.inspector.querySelector('[data-field="sync"]').checked : true;
        this.nodes = new Map();
        this.edges = [];
        this.selected = null;
        this.wiring = null;
        this.drag = null;
        this.suppressClick = false;
        this.dirty = false;
        this.changes = 0;
        this.typeLabels = {};
        this.linkMode = false;
        this.rubber = null;
        this.undoStack = [];
        this.undoKey = '';
        this.assisting = false;
        // Number of the latest refresh of the inspector. It loads texts, and the teacher may have chosen another skill by then.
        this.refreshes = 0;
        // Time of the last saving this page knows, null to save whatever others have done.
        this.revision = whole(this.root.dataset.revision, null);
        this.problems = this.root.querySelector('[data-region="st-problems"]');
        this.testouts = JSON.parse(this.root.dataset.testouts || '{}');
        this.canOverride = !!(this.inspector && this.inspector.querySelector('[data-field="testout"]'));
    }

    /**
     * Reads the map from the page and wires events.
     */
    async start() {
        prepare();
        this.viewer.nodes().forEach((el) => {
            const id = el.dataset.sectionid;
            this.nodes.set(id, {
                id,
                el,
                item: el.closest('[data-region="st-node-item"]'),
                x: parseInt(el.dataset.x, 10),
                y: parseInt(el.dataset.y, 10),
                name: el.dataset.name,
                savedName: el.dataset.name,
                sectionnum: el.dataset.sectionnum,
                total: parseInt(el.dataset.total, 10) || 0,
                tier: el.dataset.tier,
                icon: el.dataset.icon,
                color: el.dataset.color,
                xp: parseInt(el.dataset.xp, 10) || 0,
                rule: el.dataset.rule,
                rulemin: whole(el.dataset.rulemin, 80),
                sidequest: el.dataset.sidequest === '1',
                testout: parseInt(el.dataset.testout, 10) || 0,
                testoutmin: parseInt(el.dataset.testoutmin, 10) || 0,
            });
        });
        this.root.querySelectorAll('path.st-edge').forEach((path) => {
            const label = this.labels
                ? this.labels.querySelector(`[data-from="${path.dataset.from}"][data-to="${path.dataset.to}"]`) : null;
            this.edges.push({
                from: path.dataset.from,
                to: path.dataset.to,
                type: path.dataset.type,
                sync: path.dataset.sync === '1',
                path,
                label,
            });
        });
        for (const [type, key] of Object.entries(TYPE_LABELS)) {
            this.typeLabels[type] = await getString(key, 'format_skilltree');
        }

        this.root.addEventListener('click', (e) => this.handleClick(e), true);
        this.root.addEventListener('keydown', (e) => this.handleKey(e));
        this.root.addEventListener('pointerdown', (e) => this.dragStart(e));
        this.root.addEventListener('pointermove', (e) => this.dragMove(e));
        this.root.addEventListener('pointerup', (e) => this.dragEnd(e));
        this.root.addEventListener('pointercancel', (e) => this.dragEnd(e));
        if (this.inspector) {
            this.inspector.addEventListener('input', (e) => this.fieldChanged(e));
            this.inspector.addEventListener('change', (e) => this.fieldChanged(e));
        }
        window.addEventListener('beforeunload', (e) => {
            if (this.dirty) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
    }

    /**
     * Click handling, run before the viewer so that a click on a skill selects it instead of opening the drawer.
     *
     * @param {MouseEvent} e The event.
     */
    handleClick(e) {
        const swatch = e.target.closest('.st-swatch');
        if (swatch) {
            e.preventDefault();
            this.setColor(swatch.dataset.color);
            return;
        }
        const action = e.target.closest('[data-action]');
        if (action) {
            this.runAction(action, e);
            return;
        }
        const node = e.target.closest('[data-region="st-node"]');
        if (!node) {
            return;
        }
        e.stopPropagation();
        if (this.suppressClick) {
            this.suppressClick = false;
            return;
        }
        this.viewer.highlight([]);
        const id = node.dataset.sectionid;
        if (this.wiring) {
            this.finishLink(id);
        } else if (this.linkMode) {
            this.startWiring(id);
        } else {
            this.select(id);
        }
    }

    /**
     * Ends the link that is being drawn at a skill. In link mode the next link starts there, so a path takes one click per skill.
     *
     * @param {string} id Section id of the skill that was chosen.
     */
    finishLink(id) {
        const from = this.wiring;
        const known = this.edges.some((edge) => edge.from === from && edge.to === id);
        // Along a path, an existing link is only passed; everywhere else it is worth a message.
        const linked = from !== id && ((this.linkMode && known) || this.addLink(from, id, 'and', this.syncDefault));
        if (linked || !this.linkMode || from === id) {
            this.stopWiring();
        }
        if (linked && this.linkMode) {
            this.startWiring(id);
        }
    }

    /**
     * Turns link mode on or off.
     */
    toggleLinkMode() {
        this.stopWiring();
        this.linkMode = !this.linkMode;
        this.root.classList.toggle('st-linking', this.linkMode);
        this.root.querySelectorAll('[data-action="st-linkmode"][aria-pressed]').forEach((button) => {
            button.setAttribute('aria-pressed', this.linkMode ? 'true' : 'false');
            button.classList.toggle('active', this.linkMode);
        });
        if (this.linkMode) {
            if (this.selected) {
                this.deselect();
            }
            this.hideStart();
            this.guide('guide_linkfirst');
        } else {
            this.guide('');
        }
    }

    /**
     * Shows the next step above the map and announces it.
     *
     * @param {string} key Language string, empty to hide the line.
     * @param {Object|string|number} [a] Placeholder of the string.
     */
    guide(key, a) {
        const region = this.root.querySelector('[data-region="st-guide"]');
        region.dataset.key = key;
        if (!key) {
            region.hidden = true;
            return;
        }
        getString(key, 'format_skilltree', a).then((text) => {
            if (region.dataset.key === key) {
                region.textContent = text;
                region.hidden = false;
                this.viewer.announce(text);
            }
            return text;
        }).catch(Notification.exception);
    }

    /**
     * Removes the start panel once the teacher has chosen a way.
     */
    hideStart() {
        const start = this.root.querySelector('[data-region="st-start"]');
        if (start) {
            start.hidden = true;
        }
    }

    /**
     * Opens one of the dialogs, whose code is loaded only when it is needed.
     *
     * @param {string} name Function of the assistant module.
     */
    assist(name) {
        if (this.assisting) {
            // The dialog takes a moment to appear, and a second click must not open another one.
            return;
        }
        this.assisting = true;
        clear(this.problems);
        const pending = new Pending('format_skilltree/editor:assist');
        import('format_skilltree/skilltree_assistant')
            .then((assistant) => assistant[name](this))
            .catch((error) => tell(this.problems, error))
            .finally(() => {
                this.assisting = false;
                pending.resolve();
            });
    }

    /**
     * State of the map that Undo can bring back.
     *
     * @returns {Object}
     */
    snapshot() {
        return {
            nodes: [...this.nodes.values()].map((node) => Object.fromEntries(['id', ...FIELDS].map((name) => [name, node[name]]))),
            edges: this.edges.map(({from, to, type, sync}) => ({from, to, type, sync})),
        };
    }

    /**
     * Remembers the current state before a change.
     *
     * @param {string} [key] Changes with the same key in a row, such as typing a name, become one step.
     */
    remember(key = '') {
        if (key && key === this.undoKey) {
            return;
        }
        this.undoKey = key;
        this.undoStack.push(this.snapshot());
        if (this.undoStack.length > MAX_UNDO) {
            this.undoStack.shift();
        }
        this.root.querySelector('[data-action="st-undo"]').disabled = false;
    }

    /**
     * Takes back the last change.
     */
    undo() {
        const state = this.undoStack.pop();
        if (!state) {
            return;
        }
        this.stopWiring();
        this.undoKey = '';
        state.nodes.forEach((saved) => this.applyNode(this.nodes.get(saved.id), saved));
        this.replaceEdges(state.edges);
        this.updateExtent();
        this.markDirty();
        this.refreshInspector();
        const button = this.root.querySelector('[data-action="st-undo"]');
        button.disabled = !this.undoStack.length;
        if (button.disabled) {
            this.root.querySelector('[data-action="st-save"]').focus();
        }
        getString('undone', 'format_skilltree').then((text) => this.viewer.announce(text)).catch(Notification.exception);
    }

    /**
     * Sets several settings of a skill and shows them on its card.
     *
     * @param {Object} node The skill.
     * @param {Object} values New values; missing ones stay.
     */
    applyNode(node, values) {
        node.el.classList.remove(`st-tier-${node.tier}`);
        FIELDS.forEach((name) => {
            node[name] = values[name] ?? node[name];
        });
        node.el.classList.add(`st-tier-${node.tier}`);
        node.el.classList.toggle('is-sidequest', node.sidequest);
        node.el.dataset.name = node.name;
        node.el.querySelector('[data-region="st-node-name"]').textContent = node.name;
        this.updateIcon(node);
        this.showColor(node);
        this.moveNode(node, node.x, node.y);
    }

    /**
     * Replaces all links.
     *
     * @param {Object[]} edges Links with from, to, type and sync.
     */
    replaceEdges(edges) {
        this.edges.forEach((edge) => this.eraseEdge(edge));
        this.edges = [];
        edges.forEach((edge) => this.createEdge(edge.from, edge.to, edge.type, edge.sync));
    }

    /**
     * Shows a proposed map in the editor. Nothing is saved, and one Undo brings the old map back.
     *
     * @param {Object[]} nodes Skills with id and new values.
     * @param {Object[]} edges Links with from, to, type and sync.
     */
    async propose(nodes, edges) {
        this.remember();
        this.stopWiring();
        this.hideStart();
        this.replaceEdges([]);
        nodes.forEach((values) => {
            const node = this.nodes.get(values.id);
            if (node) {
                this.applyNode(node, {tier: values.tier, sidequest: values.sidequest});
            }
        });
        await this.animate(nodes.filter((values) => this.nodes.has(values.id))
            .map((values) => ({sectionid: values.id, posx: values.x, posy: values.y})));
        this.replaceEdges(edges.filter((edge) => this.nodes.has(edge.from) && this.nodes.has(edge.to)));
        this.releaseSideQuests();
        this.updateExtent();
        this.markDirty();
        this.refreshInspector();
        this.viewer.moved = false;
        this.viewer.fit();
    }

    /**
     * Runs an editor action; other actions are left to the viewer.
     *
     * @param {HTMLElement} action The element with data-action.
     * @param {Event} e The event.
     */
    runAction(action, e) {
        const id = action.dataset.sectionid;
        const handlers = {
            'st-port-out': () => {
                if (this.suppressClick) {
                    this.suppressClick = false;
                } else if (this.wiring && this.wiring !== id) {
                    this.finishLink(id);
                } else if (this.wiring) {
                    this.stopWiring();
                } else {
                    this.startWiring(id);
                }
            },
            'st-port-in': () => {
                if (this.wiring) {
                    this.finishLink(id);
                } else {
                    this.select(id);
                    this.inspector.querySelector('[data-region="st-add-from"]').focus();
                }
            },
            'st-save': () => this.save(),
            'st-tidy': () => this.tidy(),
            'st-inspector-close': () => this.deselect(),
            'st-add-link': () => this.addFromInspector(),
            'st-remove-link': () => this.removeLink(action.dataset.from, action.dataset.to),
            'st-edge-select': () => this.select(action.dataset.to),
            'st-linkmode': () => this.toggleLinkMode(),
            'st-undo': () => this.undo(),
            'st-autobuild': () => this.assist('autobuild'),
            'st-syllabus': () => this.assist('syllabus'),
            'st-add-skill': () => this.assist('addSkill'),
            'st-show-skills': () => this.viewer.highlight(action.dataset.ids.split(' ')),
        };
        if (handlers[action.dataset.action]) {
            e.preventDefault();
            e.stopPropagation();
            handlers[action.dataset.action]();
        }
    }

    /**
     * Keyboard handling: arrows move the focused skill, Escape cancels linking.
     *
     * @param {KeyboardEvent} e The event.
     */
    handleKey(e) {
        if (e.key === 'Escape' && (this.wiring || this.linkMode)) {
            e.preventDefault();
            if (this.wiring) {
                this.stopWiring();
            } else {
                this.toggleLinkMode();
            }
            return;
        }
        if ((e.ctrlKey || e.metaKey) && !e.shiftKey && e.key.toLowerCase() === 'z' && !e.target.matches('input, textarea')) {
            e.preventDefault();
            this.undo();
            return;
        }
        const el = e.target.closest('[data-region="st-node"]');
        const moves = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]};
        if (!el || !moves[e.key]) {
            return;
        }
        e.preventDefault();
        const node = this.nodes.get(el.dataset.sectionid);
        const step = GRID * (e.shiftKey ? 5 : 1);
        this.remember(`move-${node.id}`);
        this.moveNode(node, node.x + moves[e.key][0] * step, node.y + moves[e.key][1] * step);
        this.updateExtent();
        this.markDirty();
        getString('moved', 'format_skilltree', {name: node.name, x: node.x, y: node.y})
            .then((text) => this.viewer.announce(text)).catch(Notification.exception);
    }

    /**
     * Starts dragging a skill.
     *
     * @param {PointerEvent} e The event.
     */
    dragStart(e) {
        const port = e.target.closest('[data-action="st-port-out"]');
        if (port && e.button === 0 && !this.wiring) {
            this.rubberStart(port, e);
            return;
        }
        const el = e.target.closest('[data-region="st-node"]');
        if (!el || e.button !== 0 || this.wiring || this.linkMode) {
            return;
        }
        const node = this.nodes.get(el.dataset.sectionid);
        this.drag = {node, id: e.pointerId, px: e.clientX, py: e.clientY, ox: node.x, oy: node.y, moved: false};
        el.setPointerCapture(e.pointerId);
    }

    /**
     * Starts pulling a line from the dot of a skill.
     *
     * @param {HTMLElement} port The dot.
     * @param {PointerEvent} e The event.
     */
    rubberStart(port, e) {
        this.rubber = {from: port.dataset.sectionid, port, id: e.pointerId, px: e.clientX, py: e.clientY, path: null, target: null};
        port.setPointerCapture(e.pointerId);
    }

    /**
     * Draws the line to the pointer and marks the skill under it.
     *
     * @param {PointerEvent} e The event.
     */
    rubberMove(e) {
        const rubber = this.rubber;
        if (!rubber.path) {
            if (Math.hypot(e.clientX - rubber.px, e.clientY - rubber.py) < 6) {
                return;
            }
            this.startWiring(rubber.from);
            rubber.path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            rubber.path.setAttribute('class', 'st-edge st-edge-rubber');
            this.svg.appendChild(rubber.path);
        }
        const box = this.viewer.viewport.getBoundingClientRect();
        const x = (e.clientX - box.left - this.viewer.x) / this.viewer.scale;
        const y = (e.clientY - box.top - this.viewer.y) / this.viewer.scale;
        const from = this.nodes.get(rubber.from);
        rubber.path.setAttribute('d', `M${from.x + this.viewer.nodeWidth} ${from.y + this.viewer.nodeHeight / 2 + 8} L${x} ${y}`);
        const under = document.elementFromPoint(e.clientX, e.clientY);
        const item = under ? under.closest('[data-region="st-node-item"]') : null;
        const target = item && this.root.contains(item) && item.dataset.sectionid !== rubber.from ? item : null;
        if (target !== rubber.target) {
            if (rubber.target) {
                rubber.target.classList.remove('is-target');
            }
            if (target) {
                target.classList.add('is-target');
            }
            rubber.target = target;
        }
    }

    /**
     * Links to the skill where the line was dropped. Without any movement it was a click, which starts linking as usual.
     *
     * @param {PointerEvent} e The event.
     */
    rubberEnd(e) {
        const {port, path, target} = this.rubber;
        port.releasePointerCapture(e.pointerId);
        this.rubber = null;
        if (!path) {
            return;
        }
        path.remove();
        this.ignoreNextClick();
        if (target && e.type === 'pointerup') {
            target.classList.remove('is-target');
            this.finishLink(target.dataset.sectionid);
        } else {
            this.stopWiring();
        }
    }

    /**
     * Drops the click that browsers send after a drag. Not all do, so the mark goes away by itself.
     */
    ignoreNextClick() {
        this.suppressClick = true;
        window.setTimeout(() => {
            this.suppressClick = false;
        }, 50);
    }

    /**
     * Moves the dragged skill on the grid.
     *
     * @param {PointerEvent} e The event.
     */
    dragMove(e) {
        if (this.rubber && this.rubber.id === e.pointerId) {
            this.rubberMove(e);
            return;
        }
        if (!this.drag || this.drag.id !== e.pointerId) {
            return;
        }
        const dx = (e.clientX - this.drag.px) / this.viewer.scale;
        const dy = (e.clientY - this.drag.py) / this.viewer.scale;
        if (!this.drag.moved && Math.hypot(dx, dy) < 4) {
            return;
        }
        if (!this.drag.moved) {
            this.remember();
        }
        this.drag.moved = true;
        this.drag.node.item.classList.add('is-dragging');
        this.moveNode(this.drag.node, this.drag.ox + dx, this.drag.oy + dy);
    }

    /**
     * Ends dragging.
     *
     * @param {PointerEvent} e The event.
     */
    dragEnd(e) {
        if (this.rubber && this.rubber.id === e.pointerId) {
            this.rubberEnd(e);
            return;
        }
        if (!this.drag || this.drag.id !== e.pointerId) {
            return;
        }
        const {node, moved} = this.drag;
        node.el.releasePointerCapture(e.pointerId);
        node.item.classList.remove('is-dragging');
        this.drag = null;
        if (moved) {
            this.ignoreNextClick();
            this.updateExtent();
            this.markDirty();
        }
    }

    /**
     * Places a skill and redraws its links.
     *
     * @param {Object} node The skill.
     * @param {number} x Left.
     * @param {number} y Top.
     */
    moveNode(node, x, y) {
        node.x = snap(x);
        node.y = snap(y);
        node.item.style.left = `${node.x}px`;
        node.item.style.top = `${node.y}px`;
        node.el.dataset.x = node.x;
        node.el.dataset.y = node.y;
        this.edges.filter((edge) => edge.from === node.id || edge.to === node.id).forEach((edge) => this.drawEdge(edge));
    }

    /**
     * Grows the canvas to hold every skill.
     */
    updateExtent() {
        let width = 0;
        let height = 0;
        this.nodes.forEach((node) => {
            width = Math.max(width, node.x + this.viewer.nodeWidth + MARGIN);
            height = Math.max(height, node.y + this.viewer.nodeHeight + MARGIN);
        });
        this.viewer.resize(width, height);
    }

    /**
     * Draws the path and the label of a link.
     *
     * @param {Object} edge The link.
     */
    drawEdge(edge) {
        const from = this.nodes.get(edge.from);
        const to = this.nodes.get(edge.to);
        const points = edgePoints(from.x, from.y, to.x, to.y, this.viewer.nodeWidth, this.viewer.nodeHeight);
        edge.path.setAttribute('d', edgePath(points));
        edge.path.setAttribute('class', `st-edge st-edge-${edge.type}`);
        edge.path.setAttribute('marker-end', `url(#${this.marker})`);
        edge.path.dataset.type = edge.type;
        edge.path.dataset.sync = edge.sync ? '1' : '0';
        if (edge.label) {
            const [lx, ly] = edgeMidpoint(points);
            edge.label.style.left = `${lx}px`;
            edge.label.style.top = `${ly}px`;
            edge.label.className = `st-edge-label st-edge-label-${edge.type}`;
            edge.label.textContent = this.typeLabels[edge.type];
        }
    }

    /**
     * Starts drawing a link from a skill.
     *
     * @param {string} id Section id of the prerequisite.
     */
    startWiring(id) {
        this.wiring = id;
        this.root.classList.add('st-wiring');
        this.nodes.get(id).item.classList.add('is-wiring');
        // Skills that already lead here cannot follow it as well, so they are faded before a wrong choice is made.
        this.nodes.forEach((node) => node.item.classList.toggle('is-blocked', node.id !== id && this.reaches(node.id, id)));
        this.guide(this.linkMode ? 'guide_linknext' : 'wiringstart', this.nodes.get(id).name);
    }

    /**
     * Stops drawing a link.
     */
    stopWiring() {
        if (this.wiring && this.nodes.has(this.wiring)) {
            this.nodes.get(this.wiring).item.classList.remove('is-wiring');
        }
        this.nodes.forEach((node) => node.item.classList.remove('is-blocked'));
        if (this.wiring) {
            this.guide(this.linkMode ? 'guide_linkfirst' : '');
        }
        this.wiring = null;
        this.root.classList.remove('st-wiring');
    }

    /**
     * Whether a skill can be reached from another one along links.
     *
     * @param {string} start Section id to start from.
     * @param {string} goal Section id to find.
     * @returns {boolean}
     */
    reaches(start, goal) {
        const seen = new Set();
        const queue = [start];
        while (queue.length) {
            const current = queue.shift();
            if (current === goal) {
                return true;
            }
            if (!seen.has(current)) {
                seen.add(current);
                this.edges.filter((edge) => edge.from === current).forEach((edge) => queue.push(edge.to));
            }
        }
        return false;
    }

    /**
     * Adds a link after checking for self links, duplicates and loops.
     *
     * @param {string} from Section id of the prerequisite.
     * @param {string} to Section id of the skill it unlocks.
     * @param {string} type and, or or recommended.
     * @param {boolean} sync Whether the link is copied into access restrictions.
     * @returns {boolean} Whether the link was added.
     */
    addLink(from, to, type, sync) {
        let problem = null;
        if (from === to) {
            problem = 'linkself';
        } else if (this.edges.some((edge) => edge.from === from && edge.to === to)) {
            problem = 'linkduplicate';
        } else if (this.reaches(to, from)) {
            problem = 'linkloop';
        }
        const names = {from: this.nodes.get(from).name, to: this.nodes.get(to).name};
        if (problem) {
            getString(problem, 'format_skilltree', names).then((text) => {
                this.viewer.announce(text);
                // A toast prints HTML, and the names of the skills are text.
                const safe = document.createElement('div');
                safe.textContent = text;
                addToast(safe.innerHTML, {type: 'warning'});
                return text;
            }).catch(Notification.exception);
            return false;
        }
        const incoming = this.edges.find((edge) => edge.to === to && edge.type !== 'recommended');
        this.remember();
        this.hideStart();
        this.createEdge(from, to, type === 'recommended' || !incoming ? type : incoming.type, sync);
        const isreleased = this.releaseSideQuests();
        this.markDirty();
        this.refreshInspector();
        getString(isreleased ? 'linkadded_sidequest' : 'linkadded', 'format_skilltree', names)
            .then((text) => this.viewer.announce(text)).catch(Notification.exception);
        return true;
    }

    /**
     * Draws a new link.
     *
     * @param {string} from Section id of the prerequisite.
     * @param {string} to Section id of the skill it unlocks.
     * @param {string} type and, or or recommended.
     * @param {boolean} sync Whether the link is copied into access restrictions.
     */
    createEdge(from, to, type, sync) {
        const edge = {
            from,
            to,
            type,
            sync,
            path: document.createElementNS('http://www.w3.org/2000/svg', 'path'),
            label: null,
        };
        edge.path.dataset.from = from;
        edge.path.dataset.to = to;
        this.svg.appendChild(edge.path);
        if (this.labels) {
            edge.label = document.createElement('span');
            edge.label.dataset.from = from;
            edge.label.dataset.to = to;
            edge.label.dataset.action = 'st-edge-select';
            this.labels.appendChild(edge.label);
        }
        this.edges.push(edge);
        this.drawEdge(edge);
    }

    /**
     * Removes the drawing of a link.
     *
     * @param {Object} edge The link.
     */
    eraseEdge(edge) {
        edge.path.remove();
        if (edge.label) {
            edge.label.remove();
        }
    }

    /**
     * Links from an optional side-quest to the main path never lock, as \format_skilltree\manager enforces on saving.
     *
     * @returns {boolean} Whether a link was changed.
     */
    releaseSideQuests() {
        let changed = false;
        this.edges.forEach((edge) => {
            const blocks = edge.type !== 'recommended'
                && this.nodes.get(edge.from).sidequest && !this.nodes.get(edge.to).sidequest;
            if (blocks) {
                edge.type = 'recommended';
                edge.sync = false;
                this.drawEdge(edge);
                changed = true;
            }
        });
        return changed;
    }

    /**
     * Removes a link.
     *
     * @param {string} from Section id of the prerequisite.
     * @param {string} to Section id of the skill it unlocks.
     */
    removeLink(from, to) {
        const index = this.edges.findIndex((edge) => edge.from === from && edge.to === to);
        if (index < 0) {
            return;
        }
        this.remember();
        const [edge] = this.edges.splice(index, 1);
        this.eraseEdge(edge);
        this.markDirty();
        this.refreshInspector();
        getString('linkremoved', 'format_skilltree', {from: this.nodes.get(from).name, to: this.nodes.get(to).name})
            .then((text) => this.viewer.announce(text)).catch(Notification.exception);
    }

    /**
     * Adds the prerequisite chosen in the inspector.
     */
    addFromInspector() {
        const from = this.inspector.querySelector('[data-region="st-add-from"]').value;
        const kind = this.inspector.querySelector('[data-region="st-add-type"]').value;
        if (!from || !this.selected) {
            return;
        }
        const condition = this.inspector.querySelector('[data-field="condition"]').value;
        const sync = this.inspector.querySelector('[data-field="sync"]').checked;
        this.addLink(from, this.selected, kind === 'recommended' ? 'recommended' : condition, sync);
    }

    /**
     * Selects a skill and shows the inspector.
     *
     * @param {string} id Section id.
     */
    select(id) {
        this.selected = id;
        this.nodes.forEach((node) => node.el.classList.toggle('is-selected', node.id === id));
        this.viewer.closeDrawer(false);
        this.inspector.hidden = false;
        this.root.classList.add('st-inspector-open');
        this.refreshInspector();
        // The refresh leaves a name alone while somebody is typing in the field, so it is filled in before it gets the focus.
        const name = this.inspector.querySelector('[data-field="name"]');
        name.value = this.nodes.get(id).name;
        name.focus();
    }

    /**
     * Closes the inspector.
     */
    deselect() {
        const node = this.selected ? this.nodes.get(this.selected) : null;
        this.selected = null;
        this.nodes.forEach((item) => item.el.classList.remove('is-selected'));
        this.inspector.hidden = true;
        this.root.classList.remove('st-inspector-open');
        if (node) {
            node.el.focus();
        }
    }

    /**
     * Fills the inspector with the selected skill.
     */
    async refreshInspector() {
        if (!this.selected || !this.inspector) {
            return;
        }
        const refresh = ++this.refreshes;
        const node = this.nodes.get(this.selected);
        const field = (name) => this.inspector.querySelector(`[data-field="${name}"]`);
        this.inspector.querySelector('[data-region="st-inspector-name"]').textContent = node.name;
        const info = await getString('sectioninfo', 'format_skilltree', {num: node.sectionnum, total: node.total});
        if (refresh !== this.refreshes) {
            return;
        }
        this.inspector.querySelector('[data-region="st-inspector-section"]').textContent = info;
        const open = this.inspector.querySelector('[data-region="st-inspector-open"]');
        open.href = `${M.cfg.wwwroot}/course/view.php?id=${this.courseid}#section-${node.sectionnum}`;
        if (document.activeElement !== field('name')) {
            field('name').value = node.name;
        }
        field('xp').value = node.xp;
        field('tier').value = node.tier;
        field('rule').value = node.rule;
        field('rulemin').value = node.rulemin;
        field('icon').value = node.icon;
        this.inspector.querySelector('[data-region="st-rulemin"]').hidden = node.rule !== 'grade';
        field('sidequest').checked = node.sidequest;
        if (this.canOverride) {
            await this.renderTestout(node);
            if (refresh !== this.refreshes) {
                return;
            }
        }
        this.inspector.querySelectorAll('.st-swatch').forEach((swatch) => {
            swatch.setAttribute('aria-checked', swatch.dataset.color === node.color ? 'true' : 'false');
        });

        const incoming = this.edges.filter((edge) => edge.to === node.id);
        const required = incoming.filter((edge) => edge.type !== 'recommended');
        field('condition').value = required.some((edge) => edge.type === 'or') ? 'or' : 'and';
        field('sync').checked = required.length ? required.some((edge) => edge.sync) : this.syncDefault;
        const chips = await this.chips(incoming);
        if (refresh !== this.refreshes) {
            return;
        }
        this.inspector.querySelector('[data-region="st-links-in"]').replaceChildren(...chips);
        this.renderChoices(incoming);

        const unlocks = this.edges.filter((edge) => edge.from === node.id).map((edge) => this.nodes.get(edge.to).name);
        const next = unlocks.length
            ? await getString('unlocksnext', 'format_skilltree', unlocks.join(', '))
            : await getString('nounlocks', 'format_skilltree');
        if (refresh === this.refreshes) {
            this.inspector.querySelector('[data-region="st-unlocks"]').textContent = next;
        }
    }

    /**
     * Shows the test-out settings of the selected skill.
     *
     * @param {Object} node The skill.
     */
    async renderTestout(node) {
        const choices = this.testouts[node.id] || [];
        const field = (name) => this.inspector.querySelector(`[data-field="${name}"]`);
        const chosen = choices.find((choice) => choice.cmid === node.testout);
        const options = choices.map((choice) => new Option(choice.name, choice.cmid, false, choice.cmid === node.testout));
        if (node.testout && !chosen) {
            // The activity was moved or lost its grade and tracking. It stays listed, so that the teacher can see and change it.
            options.unshift(new Option(await getString('testout_missing', 'format_skilltree'), node.testout, false, true));
        }
        const hint = await getString(options.length ? 'testout_hint' : 'testout_none', 'format_skilltree');
        if (this.selected !== node.id) {
            return;
        }
        field('testoutcmid').replaceChildren(...options);
        field('testout').checked = node.testout > 0;
        field('testout').disabled = !choices.length && !node.testout;
        field('testoutmin').value = node.testoutmin || 80;
        this.inspector.querySelector('[data-region="st-testout"]').hidden = !node.testout;
        this.inspector.querySelector('[data-region="st-testoutmin"]').hidden = !chosen || !chosen.graded;
        this.inspector.querySelector('[data-region="st-testout-hint"]').textContent = hint;
    }

    /**
     * Chooses the test-out activity of a skill.
     *
     * @param {Object} node The skill.
     * @param {number} cmid Course module id, 0 for none.
     */
    setTestout(node, cmid) {
        const choice = (this.testouts[node.id] || []).find((item) => item.cmid === cmid);
        node.testout = cmid;
        node.testoutmin = choice && choice.graded ? node.testoutmin || 80 : 0;
        this.renderTestout(node).catch(Notification.exception);
    }

    /**
     * The prerequisites of the selected skill as removable chips.
     *
     * @param {Object[]} incoming Links into the selected skill.
     * @returns {Promise<HTMLElement[]>}
     */
    async chips(incoming) {
        const chips = [];
        for (const edge of incoming) {
            const name = this.nodes.get(edge.from).name;
            const chip = document.createElement('li');
            chip.className = `st-chip st-chip-${edge.type}`;
            const label = document.createElement('span');
            label.textContent = edge.type === 'recommended'
                ? `${name} (${await getString('optional', 'format_skilltree')})` : name;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'st-chip-remove';
            remove.dataset.action = 'st-remove-link';
            remove.dataset.from = edge.from;
            remove.dataset.to = edge.to;
            remove.setAttribute('aria-label', await getString('removelink', 'format_skilltree', name));
            remove.innerHTML = '<i class="icon fa fa-xmark m-0" aria-hidden="true"></i>';
            chip.append(label, remove);
            chips.push(chip);
        }
        if (!chips.length) {
            const empty = document.createElement('li');
            empty.className = 'st-muted small';
            empty.textContent = await getString('noprerequisites', 'format_skilltree');
            chips.push(empty);
        }
        return chips;
    }

    /**
     * Offers the skills that can still become prerequisites of the selected skill.
     *
     * @param {Object[]} incoming Links into the selected skill.
     */
    renderChoices(incoming) {
        const select = this.inspector.querySelector('[data-region="st-add-from"]');
        const taken = new Set(incoming.map((edge) => edge.from));
        const options = [];
        this.nodes.forEach((node) => {
            if (node.id !== this.selected && !taken.has(node.id) && !this.reaches(this.selected, node.id)) {
                options.push(new Option(node.name, node.id));
            }
        });
        select.replaceChildren(...options);
        select.disabled = !options.length;
        this.inspector.querySelector('[data-action="st-add-link"]').disabled = !options.length;
    }

    /**
     * Applies an inspector field to the selected skill.
     *
     * @param {Event} e The input or change event.
     */
    fieldChanged(e) {
        const name = e.target.dataset.field;
        if (!name || !this.selected) {
            return;
        }
        const node = this.nodes.get(this.selected);
        const value = e.target.value;
        const incoming = this.edges.filter((edge) => edge.to === node.id);
        this.remember(`${name}-${node.id}`);
        switch (name) {
            case 'name':
                node.name = value.trim() || node.savedName;
                node.el.dataset.name = node.name;
                node.el.querySelector('[data-region="st-node-name"]').textContent = node.name;
                this.inspector.querySelector('[data-region="st-inspector-name"]').textContent = node.name;
                break;
            case 'xp':
                node.xp = Math.max(0, Math.min(10000, parseInt(value, 10) || 0));
                break;
            case 'tier':
                node.el.classList.remove(`st-tier-${node.tier}`);
                node.tier = value;
                node.el.classList.add(`st-tier-${node.tier}`);
                this.updateIcon(node);
                break;
            case 'icon':
                node.icon = value;
                this.updateIcon(node);
                break;
            case 'rule':
                node.rule = value === 'grade' ? 'grade' : 'completion';
                this.inspector.querySelector('[data-region="st-rulemin"]').hidden = node.rule !== 'grade';
                break;
            case 'rulemin':
                node.rulemin = Math.max(0, Math.min(100, parseInt(value, 10) || 0));
                break;
            default:
                this.pathFieldChanged(node, name, e.target, incoming);
        }
        this.markDirty();
    }

    /**
     * Applies an inspector field that decides how a skill is reached: side-quest, test-out and unlock condition.
     *
     * @param {Object} node The selected skill.
     * @param {string} name Name of the field.
     * @param {HTMLElement} target The form element.
     * @param {Object[]} incoming Links into the skill.
     */
    pathFieldChanged(node, name, target, incoming) {
        switch (name) {
            case 'sidequest':
                node.sidequest = target.checked;
                node.el.classList.toggle('is-sidequest', node.sidequest);
                if (this.releaseSideQuests()) {
                    this.guide('sidequest_released', node.name);
                }
                break;
            case 'testout':
                this.setTestout(node, target.checked ? ((this.testouts[node.id] || [])[0] || {cmid: 0}).cmid : 0);
                break;
            case 'testoutcmid':
                this.setTestout(node, parseInt(target.value, 10) || 0);
                break;
            case 'testoutmin':
                node.testoutmin = Math.max(1, Math.min(100, parseInt(target.value, 10) || 1));
                break;
            case 'condition':
                incoming.filter((edge) => edge.type !== 'recommended').forEach((edge) => {
                    edge.type = target.value === 'or' ? 'or' : 'and';
                    this.drawEdge(edge);
                });
                break;
            case 'sync':
                incoming.filter((edge) => edge.type !== 'recommended').forEach((edge) => {
                    edge.sync = target.checked;
                    this.drawEdge(edge);
                });
                break;
            default:
                break;
        }
    }

    /**
     * Shows the chosen icon, or the tier icon, on a card.
     *
     * @param {Object} node The skill.
     */
    updateIcon(node) {
        const icon = node.el.querySelector('[data-region="st-node-icon"]');
        icon.className = `icon fa ${node.icon || TIER_ICONS[node.tier] || TIER_ICONS.core} m-0`;
    }

    /**
     * Sets the accent colour of the selected skill.
     *
     * @param {string} color Colour as #rrggbb, empty for the state colour.
     */
    setColor(color) {
        const node = this.nodes.get(this.selected);
        if (!node) {
            return;
        }
        this.remember();
        node.color = color;
        this.showColor(node);
        this.inspector.querySelectorAll('.st-swatch').forEach((swatch) => {
            swatch.setAttribute('aria-checked', swatch.dataset.color === color ? 'true' : 'false');
        });
        this.markDirty();
    }

    /**
     * Shows the accent colour of a skill on its card.
     *
     * @param {Object} node The skill.
     */
    showColor(node) {
        node.el.classList.toggle('has-accent', node.color !== '');
        if (node.color) {
            node.el.style.setProperty('--st-accent', node.color);
        } else {
            node.el.style.removeProperty('--st-accent');
        }
    }

    /**
     * Flags unsaved changes.
     */
    markDirty() {
        this.dirty = true;
        this.changes++;
        this.root.querySelector('[data-region="st-dirty"]').hidden = false;
        this.settleIssues().catch(Notification.exception);
    }

    /**
     * Takes skills out of the finding "not linked" as soon as they have a link; the server checks everything again on saving.
     */
    async settleIssues() {
        const item = this.root.querySelector('[data-region="st-issue-list"] li[data-type="orphan"]');
        if (!item) {
            return;
        }
        item.dataset.allids = item.dataset.allids || item.querySelector('[data-ids]').dataset.ids;
        const linked = new Set(this.edges.flatMap((edge) => [edge.from, edge.to]));
        const ids = item.dataset.allids.split(' ').filter((id) => !linked.has(id));
        item.hidden = !ids.length;
        item.querySelector('[data-ids]').dataset.ids = ids.join(' ');
        const region = this.root.querySelector('[data-region="st-issues"]');
        const count = region.querySelectorAll('[data-region="st-issue-list"] li:not([hidden])').length;
        region.querySelector('[data-region="st-issue-count"]').textContent = count;
        region.hidden = !count;
        if (ids.length) {
            item.querySelector('span').textContent = await getString('lint_orphan', 'format_skilltree', await this.issueNames(ids));
        }
    }

    /**
     * Names of the skills of a finding, shortened when there are many.
     *
     * @param {Array} ids Section ids.
     * @returns {Promise<string>}
     */
    async issueNames(ids) {
        const names = ids.map((id) => (this.nodes.get(String(id)) || {name: String(id)}).name);
        const shown = names.slice(0, NAMES_PER_ISSUE).join(', ');
        if (names.length <= NAMES_PER_ISSUE) {
            return shown;
        }
        return getString('namesandmore', 'format_skilltree', {names: shown, more: names.length - NAMES_PER_ISSUE});
    }

    /**
     * Moves every skill to the positions proposed by the server for the chosen layout. Nothing is saved yet.
     */
    async tidy() {
        const pending = new Pending('format_skilltree/editor:tidy');
        clear(this.problems);
        try {
            const mode = this.root.querySelector('[data-region="st-layout-mode"]').value;
            const result = await request('format_skilltree_auto_layout', {courseid: this.courseid, treemode: mode});
            const targets = result.positions.filter((p) => this.nodes.has(String(p.sectionid)));
            this.remember();
            await this.animate(targets);
            this.updateExtent();
            this.markDirty();
            this.viewer.moved = false;
            this.viewer.fit();
            this.viewer.announce(await getString('tidied', 'format_skilltree'));
        } catch (error) {
            tell(this.problems, error);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Glides skills to new positions, or jumps there when less motion is preferred.
     *
     * @param {Object[]} targets Positions with sectionid, posx and posy.
     * @returns {Promise}
     */
    animate(targets) {
        const moves = targets.map((p) => {
            const node = this.nodes.get(String(p.sectionid));
            return {node, x0: node.x, y0: node.y, x1: p.posx, y1: p.posy};
        });
        if (reducedMotion()) {
            moves.forEach((m) => this.moveNode(m.node, m.x1, m.y1));
            return Promise.resolve();
        }
        return new Promise((resolve) => {
            const started = performance.now();
            const step = (now) => {
                const t = Math.min(1, (now - started) / 350);
                const ease = 1 - Math.pow(1 - t, 3);
                moves.forEach((m) => {
                    m.node.x = m.x0 + (m.x1 - m.x0) * ease;
                    m.node.y = m.y0 + (m.y1 - m.y0) * ease;
                    m.node.item.style.left = `${m.node.x}px`;
                    m.node.item.style.top = `${m.node.y}px`;
                });
                if (t < 1) {
                    this.edges.forEach((edge) => this.drawEdge(edge));
                    window.requestAnimationFrame(step);
                } else {
                    moves.forEach((m) => this.moveNode(m.node, m.x1, m.y1));
                    resolve();
                }
            };
            window.requestAnimationFrame(step);
        });
    }

    /**
     * Saves positions, skill settings, links and changed names.
     *
     * @returns {Promise<boolean>} Whether the map was saved.
     */
    async save() {
        const pending = new Pending('format_skilltree/editor:save');
        const button = this.root.querySelector('[data-action="st-save"]');
        button.disabled = true;
        clear(this.problems);
        const changes = this.changes;
        try {
            const nodes = [...this.nodes.values()].map((node) => ({
                sectionid: parseInt(node.id, 10),
                posx: node.x,
                posy: node.y,
                nodetier: node.tier,
                icon: node.icon,
                colorhex: node.color,
                xppoints: node.xp,
                masteryrule: node.rule === 'grade' ? JSON.stringify({type: 'grade', min: node.rulemin}) : '',
                issidequest: node.sidequest,
                ...(this.canOverride ? {testoutcmid: node.testout, testoutmingrade: node.testoutmin} : {}),
            }));
            const edges = this.edges.map((edge) => ({
                fromsectionid: parseInt(edge.from, 10),
                tosectionid: parseInt(edge.to, 10),
                edgetype: edge.type,
                syncavailability: edge.sync,
            }));
            const renamed = [...this.nodes.values()].filter((node) => node.name !== node.savedName)
                .map((node) => ({node, id: node.id, name: node.name}));
            const result = await request('format_skilltree_save_graph', {
                courseid: this.courseid, nodes, edges, revision: this.revision,
            });
            this.revision = result.revision;
            // One after the other: each name rebuilds the course, and a name that was stored is not sent again.
            for (const {node, id, name} of renamed) {
                await request('core_update_inplace_editable', {
                    component: 'format_skilltree', itemtype: 'sectionname', itemid: parseInt(id, 10), value: name,
                });
                node.savedName = name;
            }
            await this.showIssues(result.issues);
            // Changes made while a slow server was saving are still unsaved.
            this.dirty = this.changes !== changes;
            this.root.querySelector('[data-region="st-dirty"]').hidden = !this.dirty;
            const text = await getString('saved', 'format_skilltree');
            addToast(text);
            this.viewer.announce(text);
            if (!this.linkMode) {
                this.guide('');
            }
            return true;
        } catch (error) {
            if (error.errorcode === 'error:changed') {
                // The teacher has been told. Saving once more is the decision to replace the other map.
                this.revision = null;
            }
            tell(this.problems, error);
            return false;
        } finally {
            button.disabled = false;
            pending.resolve();
        }
    }

    /**
     * Shows the findings returned by the server.
     *
     * @param {Object[]} issues Findings with type, section ids, action and url.
     */
    async showIssues(issues) {
        const region = this.root.querySelector('[data-region="st-issues"]');
        const items = await Promise.all(issues.map(async(issue) => {
            return {
                type: issue.type,
                message: await getString(`lint_${issue.type}`, 'format_skilltree', await this.issueNames(issue.ids)),
                blocking: issue.blocking,
                ids: issue.ids.join(' '),
                hasids: issue.ids.length > 0,
                isautobuild: issue.action === 'autobuild',
                url: issue.url,
                actionlabel: issue.url ? await getString(`lintaction_${issue.action}`, 'format_skilltree') : '',
            };
        }));
        region.querySelector('[data-region="st-issue-list"]').innerHTML =
            items.length ? await renderTemplate('format_skilltree/issues', {issues: items}) : '';
        region.querySelector('[data-region="st-issue-count"]').textContent = items.length;
        region.hidden = !items.length;
    }
}

/**
 * Starts the editor of a skill map.
 *
 * @param {string} rootid Id of the skill tree root element.
 */
export const init = (rootid) => {
    const viewer = initViewer(rootid);
    if (!viewer || viewer.editor) {
        return;
    }
    const pending = new Pending('format_skilltree/editor:init');
    viewer.editor = new Editor(viewer);
    viewer.editor.start().catch(Notification.exception).finally(() => pending.resolve());
};
