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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';
import {init as initViewer, edgeMidpoint, edgePath, edgePoints, reducedMotion} from 'format_skilltree/skilltree_viewer';

/** @type {number} Grid size in pixels. */
const GRID = 20;

/** @type {number} Margin kept around the outermost skills. */
const MARGIN = 40;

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
        this.typeLabels = {};
    }

    /**
     * Reads the map from the page and wires events.
     */
    async start() {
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
                rulemin: parseInt(el.dataset.rulemin, 10) || 80,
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
        if (this.wiring) {
            this.addLink(this.wiring, node.dataset.sectionid, 'and', this.syncDefault);
            this.stopWiring();
        } else {
            this.select(node.dataset.sectionid);
        }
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
            'st-port-out': () => (this.wiring === id ? this.stopWiring() : this.startWiring(id)),
            'st-port-in': () => {
                if (this.wiring) {
                    this.addLink(this.wiring, id, 'and', this.syncDefault);
                    this.stopWiring();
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
        if (e.key === 'Escape' && this.wiring) {
            e.preventDefault();
            this.stopWiring();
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
        const el = e.target.closest('[data-region="st-node"]');
        if (!el || e.button !== 0 || this.wiring) {
            return;
        }
        const node = this.nodes.get(el.dataset.sectionid);
        this.drag = {node, id: e.pointerId, px: e.clientX, py: e.clientY, ox: node.x, oy: node.y, moved: false};
        el.setPointerCapture(e.pointerId);
    }

    /**
     * Moves the dragged skill on the grid.
     *
     * @param {PointerEvent} e The event.
     */
    dragMove(e) {
        if (!this.drag || this.drag.id !== e.pointerId) {
            return;
        }
        const dx = (e.clientX - this.drag.px) / this.viewer.scale;
        const dy = (e.clientY - this.drag.py) / this.viewer.scale;
        if (!this.drag.moved && Math.hypot(dx, dy) < 4) {
            return;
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
        if (!this.drag || this.drag.id !== e.pointerId) {
            return;
        }
        const {node, moved} = this.drag;
        node.el.releasePointerCapture(e.pointerId);
        node.item.classList.remove('is-dragging');
        this.drag = null;
        if (moved) {
            this.suppressClick = true;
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
        getString('wiringstart', 'format_skilltree', this.nodes.get(id).name)
            .then((text) => this.viewer.announce(text)).catch(Notification.exception);
    }

    /**
     * Stops drawing a link.
     */
    stopWiring() {
        if (this.wiring && this.nodes.has(this.wiring)) {
            this.nodes.get(this.wiring).item.classList.remove('is-wiring');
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
        const edge = {
            from,
            to,
            type: type === 'recommended' || !incoming ? type : incoming.type,
            sync,
            path: document.createElementNS('http://www.w3.org/2000/svg', 'path'),
            label: null,
        };
        edge.path.dataset.from = from;
        edge.path.dataset.to = to;
        edge.path.setAttribute('marker-end', `url(#${this.marker})`);
        this.svg.appendChild(edge.path);
        if (this.labels) {
            edge.label = document.createElement('span');
            edge.label.dataset.from = from;
            edge.label.dataset.to = to;
            this.labels.appendChild(edge.label);
        }
        this.edges.push(edge);
        this.drawEdge(edge);
        this.markDirty();
        this.refreshInspector();
        getString('linkadded', 'format_skilltree', names)
            .then((text) => this.viewer.announce(text)).catch(Notification.exception);
        return true;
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
        const [edge] = this.edges.splice(index, 1);
        edge.path.remove();
        if (edge.label) {
            edge.label.remove();
        }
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
        this.inspector.querySelector('[data-field="name"]').focus();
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
        const node = this.nodes.get(this.selected);
        const field = (name) => this.inspector.querySelector(`[data-field="${name}"]`);
        this.inspector.querySelector('[data-region="st-inspector-name"]').textContent = node.name;
        this.inspector.querySelector('[data-region="st-inspector-section"]').textContent =
            await getString('sectioninfo', 'format_skilltree', {num: node.sectionnum, total: node.total});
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
        this.inspector.querySelectorAll('.st-swatch').forEach((swatch) => {
            swatch.setAttribute('aria-checked', swatch.dataset.color === node.color ? 'true' : 'false');
        });

        const incoming = this.edges.filter((edge) => edge.to === node.id);
        const required = incoming.filter((edge) => edge.type !== 'recommended');
        field('condition').value = required.some((edge) => edge.type === 'or') ? 'or' : 'and';
        field('sync').checked = incoming.length ? incoming.some((edge) => edge.sync) : this.syncDefault;
        await this.renderChips(incoming);
        this.renderChoices(incoming);

        const unlocks = this.edges.filter((edge) => edge.from === node.id).map((edge) => this.nodes.get(edge.to).name);
        this.inspector.querySelector('[data-region="st-unlocks"]').textContent = unlocks.length
            ? await getString('unlocksnext', 'format_skilltree', unlocks.join(', '))
            : await getString('nounlocks', 'format_skilltree');
    }

    /**
     * Lists the prerequisites of the selected skill as removable chips.
     *
     * @param {Object[]} incoming Links into the selected skill.
     */
    async renderChips(incoming) {
        const list = this.inspector.querySelector('[data-region="st-links-in"]');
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
        list.replaceChildren(...chips);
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
            case 'condition':
                incoming.filter((edge) => edge.type !== 'recommended').forEach((edge) => {
                    edge.type = value === 'or' ? 'or' : 'and';
                    this.drawEdge(edge);
                });
                break;
            case 'sync':
                incoming.forEach((edge) => {
                    edge.sync = e.target.checked;
                    this.drawEdge(edge);
                });
                break;
            default:
                return;
        }
        this.markDirty();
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
        node.color = color;
        node.el.classList.toggle('has-accent', color !== '');
        if (color) {
            node.el.style.setProperty('--st-accent', color);
        } else {
            node.el.style.removeProperty('--st-accent');
        }
        this.inspector.querySelectorAll('.st-swatch').forEach((swatch) => {
            swatch.setAttribute('aria-checked', swatch.dataset.color === color ? 'true' : 'false');
        });
        this.markDirty();
    }

    /**
     * Flags unsaved changes.
     */
    markDirty() {
        this.dirty = true;
        this.root.querySelector('[data-region="st-dirty"]').hidden = false;
    }

    /**
     * Moves every skill to the positions proposed by the server for the chosen layout. Nothing is saved yet.
     */
    async tidy() {
        const pending = new Pending('format_skilltree/editor:tidy');
        try {
            const mode = this.root.querySelector('[data-region="st-layout-mode"]').value;
            const result = await Promise.resolve(Ajax.call([{
                methodname: 'format_skilltree_auto_layout',
                args: {courseid: this.courseid, treemode: mode},
            }])[0]);
            const targets = result.positions.filter((p) => this.nodes.has(String(p.sectionid)));
            await this.animate(targets);
            this.updateExtent();
            this.markDirty();
            this.viewer.moved = false;
            this.viewer.fit();
            this.viewer.announce(await getString('tidied', 'format_skilltree'));
        } catch (error) {
            Notification.exception(error);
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
     */
    async save() {
        const pending = new Pending('format_skilltree/editor:save');
        const button = this.root.querySelector('[data-action="st-save"]');
        button.disabled = true;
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
            }));
            const edges = this.edges.map((edge) => ({
                fromsectionid: parseInt(edge.from, 10),
                tosectionid: parseInt(edge.to, 10),
                edgetype: edge.type,
                syncavailability: edge.sync,
            }));
            const calls = [{methodname: 'format_skilltree_save_graph', args: {courseid: this.courseid, nodes, edges}}];
            const renamed = [...this.nodes.values()].filter((node) => node.name !== node.savedName);
            renamed.forEach((node) => calls.push({
                methodname: 'core_update_inplace_editable',
                args: {component: 'format_skilltree', itemtype: 'sectionname', itemid: parseInt(node.id, 10), value: node.name},
            }));
            const results = await Promise.all(Ajax.call(calls).map((call) => Promise.resolve(call)));
            renamed.forEach((node) => {
                node.savedName = node.name;
            });
            await this.showIssues(results[0].issues);
            this.dirty = false;
            this.root.querySelector('[data-region="st-dirty"]').hidden = true;
            const text = await getString('saved', 'format_skilltree');
            addToast(text);
            this.viewer.announce(text);
        } catch (error) {
            Notification.exception(error);
        } finally {
            button.disabled = false;
            pending.resolve();
        }
    }

    /**
     * Shows the non-blocking findings returned by the server.
     *
     * @param {Object[]} issues Issues with type and section ids.
     */
    async showIssues(issues) {
        const region = this.root.querySelector('[data-region="st-issues"]');
        const items = [];
        for (const issue of issues) {
            const names = issue.ids.map((id) => (this.nodes.get(String(id)) || {name: String(id)}).name).join(', ');
            const item = document.createElement('li');
            item.textContent = await getString(`lint_${issue.type}`, 'format_skilltree', names);
            items.push(item);
        }
        region.querySelector('ul').replaceChildren(...items);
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
