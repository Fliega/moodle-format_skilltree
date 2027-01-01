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
 * Skill map viewer: pan, zoom, fit, mini-map, map and list views, keyboard navigation and the skill drawer.
 *
 * @module     format_skilltree/skilltree_viewer
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {request} from 'format_skilltree/request';

/** @type {number} Height of the row of buttons on the map in pixels. */
const TOOLS_HEIGHT = 48;

/** @type {number} Smallest zoom factor. */
const MIN_ZOOM = 0.3;

/** @type {number} Largest zoom factor. */
const MAX_ZOOM = 1.75;

/** @type {number} Zoom change of one button press. */
const ZOOM_STEP = 1.2;

/** @type {Map<string, Viewer>} Viewers by root element id. */
const viewers = new Map();

/**
 * Control points of the curve between two node cards, given by their top left corners.
 *
 * Matches \format_skilltree\output\skillmap::edge_points().
 *
 * @param {number} ax Left of the source card.
 * @param {number} ay Top of the source card.
 * @param {number} bx Left of the target card.
 * @param {number} by Top of the target card.
 * @param {number} w Card width.
 * @param {number} h Card height.
 * @returns {number[]} Start, two control points and end, as x, y pairs.
 */
export const edgePoints = (ax, ay, bx, by, w, h) => {
    const dx = (bx + w / 2) - (ax + w / 2);
    const dy = (by + h / 2) - (ay + h / 2);
    let points;
    if (Math.abs(dx) >= Math.abs(dy)) {
        const sign = dx >= 0 ? 1 : -1;
        const sx = sign > 0 ? ax + w : ax;
        const sy = ay + h / 2;
        const tx = sign > 0 ? bx : bx + w;
        const ty = by + h / 2;
        const bend = sign * Math.max(40, Math.abs(tx - sx) / 2);
        points = [sx, sy, sx + bend, sy, tx - bend, ty, tx, ty];
    } else {
        const sign = dy >= 0 ? 1 : -1;
        const sx = ax + w / 2;
        const sy = sign > 0 ? ay + h : ay;
        const tx = bx + w / 2;
        const ty = sign > 0 ? by : by + h;
        const bend = sign * Math.max(40, Math.abs(ty - sy) / 2);
        points = [sx, sy, sx, sy + bend, tx, ty - bend, tx, ty];
    }
    return points.map((value) => Math.round(value));
};

/**
 * SVG path of an edge between two node cards.
 *
 * @param {number[]} p Points from {@link edgePoints}.
 * @returns {string}
 */
export const edgePath = (p) => `M${p[0]} ${p[1]} C${p[2]} ${p[3]} ${p[4]} ${p[5]} ${p[6]} ${p[7]}`;

/**
 * Middle of an edge, where the editor shows the link type.
 *
 * @param {number[]} p Points from {@link edgePoints}.
 * @returns {number[]} x and y.
 */
export const edgeMidpoint = (p) => [
    Math.round((p[0] + 3 * p[2] + 3 * p[4] + p[6]) / 8),
    Math.round((p[1] + 3 * p[3] + 3 * p[5] + p[7]) / 8),
];

/**
 * Whether the user asked for less motion.
 *
 * @returns {boolean}
 */
export const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * One skill map on the page.
 */
class Viewer {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root The skill tree root element.
     */
    constructor(root) {
        this.root = root;
        this.editing = root.dataset.editing === '1';
        this.width = parseInt(root.dataset.width, 10);
        this.height = parseInt(root.dataset.height, 10);
        this.nodeWidth = parseInt(root.dataset.nodewidth, 10);
        this.nodeHeight = parseInt(root.dataset.nodeheight, 10);
        this.viewport = root.querySelector('[data-region="st-viewport"]');
        this.stage = root.querySelector('[data-region="st-stage"]');
        this.drawer = root.querySelector('[data-region="st-drawer"]');
        this.live = root.querySelector('[data-region="st-live"]');
        this.scale = 1;
        this.x = 0;
        this.y = 0;
        this.moved = false;
        this.pan = null;
        this.drawerTrigger = null;
        this.openSection = null;
    }

    /**
     * Wires events and shows the starting view.
     */
    start() {
        this.root.addEventListener('click', (e) => this.handleClick(e));
        this.root.addEventListener('keydown', (e) => this.handleKey(e));
        window.addEventListener('hashchange', () => this.openFromHash());
        if (this.viewport) {
            this.viewport.addEventListener('pointerdown', (e) => this.panStart(e));
            this.viewport.addEventListener('pointermove', (e) => this.panMove(e));
            this.viewport.addEventListener('pointerup', (e) => this.panEnd(e));
            this.viewport.addEventListener('pointercancel', (e) => this.panEnd(e));
            this.viewport.addEventListener('wheel', (e) => this.handleWheel(e), {passive: false});
            this.root.addEventListener('focusin', (e) => {
                const node = e.target.closest('[data-region="st-node"]');
                if (node) {
                    this.ensureVisible(node);
                }
            });
            if (window.ResizeObserver) {
                new ResizeObserver(() => {
                    if (!this.moved) {
                        this.fit();
                    } else {
                        this.updateMinimap();
                    }
                }).observe(this.viewport);
            }
            const search = this.root.querySelector('[data-region="st-search"]');
            if (search) {
                search.addEventListener('input', () => this.search(search.value));
                search.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        const match = this.root.querySelector('[data-region="st-node"].is-match');
                        if (match) {
                            this.jumpTo(match.dataset.sectionid);
                        }
                    }
                });
            }
            const minimap = this.root.querySelector('[data-region="st-minimap"]');
            if (minimap) {
                minimap.addEventListener('click', (e) => this.minimapClick(e, minimap));
            }
            this.fit();
        }
        this.openFromHash();
    }

    /**
     * All node buttons.
     *
     * @returns {HTMLElement[]}
     */
    nodes() {
        return [...this.root.querySelectorAll('[data-region="st-node"]')];
    }

    /**
     * The node button of a section.
     *
     * @param {number|string} sectionid Section id.
     * @returns {HTMLElement|null}
     */
    node(sectionid) {
        return this.root.querySelector(`[data-region="st-node"][data-sectionid="${parseInt(sectionid, 10)}"]`);
    }

    /**
     * Announces a message to screen readers.
     *
     * @param {string} message The message.
     */
    announce(message) {
        if (this.live) {
            this.live.textContent = '';
            window.setTimeout(() => {
                this.live.textContent = message;
            }, 50);
        }
    }

    /**
     * Delegated click handling.
     *
     * @param {MouseEvent} e The event.
     */
    handleClick(e) {
        const action = e.target.closest('[data-action]');
        if (action && this.root.contains(action)) {
            this.runAction(action, e);
            return;
        }
        const node = e.target.closest('[data-region="st-node"]');
        if (node && !this.editing) {
            this.openDrawer(node.dataset.sectionid, node);
        }
    }

    /**
     * Runs a toolbar or drawer action.
     *
     * @param {HTMLElement} action The element with data-action.
     * @param {Event} e The event.
     */
    runAction(action, e) {
        switch (action.dataset.action) {
            case 'st-view':
                this.setView(action.dataset.view, true);
                break;
            case 'st-zoom-in':
                this.zoomBy(ZOOM_STEP);
                break;
            case 'st-zoom-out':
                this.zoomBy(1 / ZOOM_STEP);
                break;
            case 'st-fit':
                this.moved = false;
                this.fit();
                break;
            case 'st-jump':
                e.preventDefault();
                this.jumpTo(action.dataset.sectionid);
                break;
            case 'st-open':
                e.preventDefault();
                if (this.root.dataset.view === 'list') {
                    this.jumpTo(action.dataset.sectionid);
                } else {
                    this.openDrawer(action.dataset.sectionid, this.node(action.dataset.sectionid));
                }
                break;
            case 'st-close':
                this.closeDrawer();
                break;
            default:
                break;
        }
    }

    /**
     * Keyboard handling: Escape closes the drawer, arrows follow links, + and - zoom.
     *
     * @param {KeyboardEvent} e The event.
     */
    handleKey(e) {
        if (e.key === 'Escape' && this.drawer && !this.drawer.hidden) {
            e.preventDefault();
            this.closeDrawer();
            return;
        }
        const node = e.target.closest('[data-region="st-node"]');
        if (!node || this.editing) {
            return;
        }
        const keys = {
            ArrowDown: 'children',
            ArrowRight: 'children',
            ArrowUp: 'parents',
            ArrowLeft: 'parents',
        };
        if (keys[e.key]) {
            e.preventDefault();
            const related = (node.dataset[keys[e.key]] || '').split(' ').filter((id) => id !== '');
            const target = related.length ? this.node(related[0]) : null;
            if (target) {
                target.focus();
            }
        } else if (e.key === '+' || e.key === '=') {
            e.preventDefault();
            this.zoomBy(ZOOM_STEP);
        } else if (e.key === '-') {
            e.preventDefault();
            this.zoomBy(1 / ZOOM_STEP);
        }
    }

    /**
     * Highlights skills whose name contains the search text and brings the first one into view.
     *
     * @param {string} text The search text.
     */
    search(text) {
        const needle = text.trim().toLowerCase();
        let first = null;
        this.nodes().forEach((node) => {
            const match = needle !== '' && node.dataset.name.toLowerCase().includes(needle);
            node.classList.toggle('is-match', match);
            this.root.classList.toggle('st-searching', needle !== '');
            if (match && !first) {
                first = node;
            }
        });
        if (first) {
            const [nx, ny] = this.position(first);
            this.centerOn(nx + this.nodeWidth / 2, ny + this.nodeHeight / 2);
        }
    }

    /**
     * Shows where skills are: they keep their colours while the others fade, until the next click.
     *
     * @param {string[]} ids Section ids.
     */
    highlight(ids) {
        const found = this.nodes().filter((node) => {
            const match = ids.includes(node.dataset.sectionid);
            node.classList.toggle('is-match', match);
            return match;
        });
        this.root.classList.toggle('st-searching', found.length > 0);
        if (found.length) {
            const [nx, ny] = this.position(found[0]);
            this.centerOn(nx + this.nodeWidth / 2, ny + this.nodeHeight / 2);
            this.viewport.scrollIntoView({block: 'nearest', behavior: reducedMotion() ? 'auto' : 'smooth'});
        }
    }

    /**
     * Switches between the map and the list, optionally saving the choice.
     *
     * @param {string} view Either map or list.
     * @param {boolean} save Whether to store the user preference.
     */
    setView(view, save) {
        const ismap = view !== 'list';
        this.root.dataset.view = ismap ? 'map' : 'list';
        const map = this.root.querySelector('[data-region="st-map"]');
        const list = this.root.querySelector('[data-region="st-list"]');
        if (map) {
            map.hidden = !ismap;
        }
        if (list) {
            list.hidden = ismap;
        }
        this.root.querySelectorAll('[data-action="st-view"]').forEach((button) => {
            button.setAttribute('aria-pressed', button.dataset.view === this.root.dataset.view ? 'true' : 'false');
        });
        this.closeDrawer(false);
        if (ismap) {
            this.fit();
        }
        if (save) {
            const pending = new Pending('format_skilltree/viewer:view');
            // The view has changed already. That it is not remembered for the next visit is no reason to interrupt anybody.
            request('core_user_update_user_preferences', {
                preferences: [{type: 'format_skilltree_view', value: this.root.dataset.view}],
            }).catch((error) => window.console.warn(error)).finally(() => pending.resolve());
        }
    }

    /**
     * Applies the current pan and zoom.
     */
    apply() {
        if (!this.stage) {
            return;
        }
        this.stage.style.transform = `translate(${Math.round(this.x)}px, ${Math.round(this.y)}px) scale(${this.scale})`;
        const level = this.root.querySelector('[data-region="st-zoomlevel"]');
        if (level) {
            level.textContent = `${Math.round(this.scale * 100)}%`;
        }
        this.updateMinimap();
    }

    /**
     * Fits the whole map into the viewport, never enlarging it.
     */
    fit() {
        if (!this.viewport || this.viewport.clientWidth === 0) {
            return;
        }
        const vw = this.viewport.clientWidth;
        // The buttons at the top would cover the first skills.
        const vh = this.viewport.clientHeight - TOOLS_HEIGHT;
        this.scale = Math.max(MIN_ZOOM, Math.min(1, vw / this.width, vh / this.height));
        this.x = (vw - this.width * this.scale) / 2;
        this.y = TOOLS_HEIGHT + Math.max(0, (vh - this.height * this.scale) / 2);
        this.apply();
    }

    /**
     * Zooms around a point of the viewport, the centre by default.
     *
     * @param {number} factor Multiplier of the current zoom.
     * @param {number} [cx] Horizontal viewport position.
     * @param {number} [cy] Vertical viewport position.
     */
    zoomBy(factor, cx, cy) {
        if (!this.viewport) {
            return;
        }
        const px = cx ?? this.viewport.clientWidth / 2;
        const py = cy ?? this.viewport.clientHeight / 2;
        const scale = Math.max(MIN_ZOOM, Math.min(MAX_ZOOM, this.scale * factor));
        this.x = px - (px - this.x) * (scale / this.scale);
        this.y = py - (py - this.y) * (scale / this.scale);
        this.scale = scale;
        this.moved = true;
        this.apply();
    }

    /**
     * Zooms with Ctrl or Cmd and the mouse wheel; plain scrolling keeps scrolling the page.
     *
     * @param {WheelEvent} e The event.
     */
    handleWheel(e) {
        if (!e.ctrlKey && !e.metaKey) {
            return;
        }
        e.preventDefault();
        const rect = this.viewport.getBoundingClientRect();
        this.zoomBy(e.deltaY < 0 ? 1.1 : 1 / 1.1, e.clientX - rect.left, e.clientY - rect.top);
    }

    /**
     * Starts panning when the background is dragged.
     *
     * @param {PointerEvent} e The event.
     */
    panStart(e) {
        if (e.button !== 0 || e.target.closest('button, a, input, select, label')) {
            return;
        }
        this.pan = {id: e.pointerId, x: e.clientX, y: e.clientY, ox: this.x, oy: this.y};
        this.viewport.setPointerCapture(e.pointerId);
        this.viewport.classList.add('is-panning');
    }

    /**
     * Pans with the pointer.
     *
     * @param {PointerEvent} e The event.
     */
    panMove(e) {
        if (!this.pan || this.pan.id !== e.pointerId) {
            return;
        }
        this.x = this.pan.ox + e.clientX - this.pan.x;
        this.y = this.pan.oy + e.clientY - this.pan.y;
        this.moved = true;
        this.apply();
    }

    /**
     * Ends panning.
     *
     * @param {PointerEvent} e The event.
     */
    panEnd(e) {
        if (this.pan && this.pan.id === e.pointerId) {
            this.viewport.releasePointerCapture(e.pointerId);
            this.viewport.classList.remove('is-panning');
            this.pan = null;
        }
    }

    /**
     * Centres the viewport on a stage position.
     *
     * @param {number} sx Stage x.
     * @param {number} sy Stage y.
     */
    centerOn(sx, sy) {
        if (!this.viewport) {
            return;
        }
        this.x = this.viewport.clientWidth / 2 - sx * this.scale;
        this.y = this.viewport.clientHeight / 2 - sy * this.scale;
        this.moved = true;
        this.apply();
    }

    /**
     * Stage position of a node card.
     *
     * @param {HTMLElement} node The node button.
     * @returns {number[]} Left and top.
     */
    position(node) {
        return [parseInt(node.dataset.x, 10), parseInt(node.dataset.y, 10)];
    }

    /**
     * Pans just enough to bring a focused node into view.
     *
     * @param {HTMLElement} node The node button.
     */
    ensureVisible(node) {
        if (!this.viewport || this.root.dataset.view === 'list') {
            return;
        }
        const [nx, ny] = this.position(node);
        const left = this.x + nx * this.scale;
        const top = this.y + ny * this.scale;
        const right = left + this.nodeWidth * this.scale;
        const bottom = top + this.nodeHeight * this.scale;
        if (left < 0 || top < 0 || right > this.viewport.clientWidth || bottom > this.viewport.clientHeight) {
            this.centerOn(nx + this.nodeWidth / 2, ny + this.nodeHeight / 2);
        }
    }

    /**
     * Brings a skill into view and focuses it.
     *
     * @param {number|string} sectionid Section id.
     */
    jumpTo(sectionid) {
        if (this.root.dataset.view === 'list') {
            const item = this.root.querySelector(`[data-region="st-outline-item"][data-sectionid="${parseInt(sectionid, 10)}"]`);
            if (item) {
                item.scrollIntoView({behavior: reducedMotion() ? 'auto' : 'smooth', block: 'start'});
                item.querySelector('a, button')?.focus({preventScroll: true});
            }
            return;
        }
        const node = this.node(sectionid);
        if (!node) {
            return;
        }
        const [nx, ny] = this.position(node);
        this.centerOn(nx + this.nodeWidth / 2, ny + this.nodeHeight / 2);
        node.focus({preventScroll: true});
        node.classList.add('is-highlighted');
        window.setTimeout(() => node.classList.remove('is-highlighted'), 1600);
    }

    /**
     * Opens the skill drawer with a copy of the skill details.
     *
     * @param {number|string} sectionid Section id.
     * @param {HTMLElement|null} trigger Element to focus again when the drawer closes.
     */
    openDrawer(sectionid, trigger) {
        const source = this.root.querySelector(`[data-region="st-skill"][data-sectionid="${parseInt(sectionid, 10)}"]`);
        if (!this.drawer || !source) {
            return;
        }
        const copy = source.cloneNode(true);
        this.drawer.querySelector('[data-region="st-drawer-body"]').replaceChildren(copy);
        this.nodes().forEach((node) => node.classList.toggle('is-selected', node.dataset.sectionid === String(sectionid)));
        this.drawerTrigger = trigger || this.drawerTrigger;
        this.openSection = String(sectionid);
        this.drawer.hidden = false;
        this.root.classList.add('st-drawer-open');
        this.drawer.focus();
        if (source.dataset.sectionnum && window.history.replaceState) {
            window.history.replaceState(null, '', `#section-${source.dataset.sectionnum}`);
        }
    }

    /**
     * Closes the skill drawer.
     *
     * @param {boolean} [refocus=true] Whether to move focus back to the element that opened it.
     */
    closeDrawer(refocus = true) {
        if (!this.drawer || this.drawer.hidden) {
            return;
        }
        this.drawer.hidden = true;
        this.root.classList.remove('st-drawer-open');
        this.nodes().forEach((node) => node.classList.remove('is-selected'));
        this.openSection = null;
        if (window.history.replaceState && /^#section-\d+$/.test(window.location.hash)) {
            window.history.replaceState(null, '', window.location.pathname + window.location.search);
        }
        if (refocus && this.drawerTrigger && document.body.contains(this.drawerTrigger)) {
            this.drawerTrigger.focus();
        }
    }

    /**
     * Opens the skill named in the address (#section-N), as used by the course index and deep links.
     */
    openFromHash() {
        const match = /^#section-(\d+)$/.exec(window.location.hash);
        if (!match) {
            return;
        }
        const source = this.root.querySelector(`[data-region="st-skill"][data-sectionnum="${match[1]}"]`);
        if (!source || this.openSection === source.dataset.sectionid) {
            return;
        }
        this.jumpTo(source.dataset.sectionid);
        if (this.root.dataset.view !== 'list') {
            this.openDrawer(source.dataset.sectionid, this.node(source.dataset.sectionid));
        }
    }

    /**
     * Moves the viewport rectangle of the mini-map.
     */
    updateMinimap() {
        const view = this.root.querySelector('[data-region="st-minimap-view"]');
        if (!view || !this.viewport) {
            return;
        }
        // While the whole map is in view, the small one would only cover skills.
        const fits = this.x >= 0 && this.y >= 0
            && this.x + this.width * this.scale <= this.viewport.clientWidth + 1
            && this.y + this.height * this.scale <= this.viewport.clientHeight + 1;
        this.root.querySelector('[data-region="st-minimap"]').hidden = fits;
        const svg = view.ownerSVGElement;
        const ratio = parseFloat(svg.getAttribute('width')) / this.width;
        const vx = -this.x / this.scale;
        const vy = -this.y / this.scale;
        view.setAttribute('x', Math.round(vx * ratio));
        view.setAttribute('y', Math.round(vy * ratio));
        view.setAttribute('width', Math.max(4, Math.round(this.viewport.clientWidth / this.scale * ratio)));
        view.setAttribute('height', Math.max(4, Math.round(this.viewport.clientHeight / this.scale * ratio)));
    }

    /**
     * Centres the map on the point clicked in the mini-map.
     *
     * @param {MouseEvent} e The event.
     * @param {HTMLElement} minimap The mini-map container.
     */
    minimapClick(e, minimap) {
        const svg = minimap.querySelector('svg');
        const rect = svg.getBoundingClientRect();
        const ratio = parseFloat(svg.getAttribute('width')) / this.width;
        this.centerOn((e.clientX - rect.left) / ratio, (e.clientY - rect.top) / ratio);
    }

    /**
     * Updates the stage size after nodes moved.
     *
     * @param {number} width New width.
     * @param {number} height New height.
     */
    resize(width, height) {
        this.width = width;
        this.height = height;
        this.stage.style.width = `${width}px`;
        this.stage.style.height = `${height}px`;
        const edges = this.root.querySelector('[data-region="st-edges"]');
        edges.setAttribute('width', width);
        edges.setAttribute('height', height);
        this.updateMinimap();
    }
}

/**
 * Starts the viewer of a skill map, once.
 *
 * @param {string} rootid Id of the skill tree root element.
 * @returns {Viewer|null}
 */
export const init = (rootid) => {
    if (viewers.has(rootid)) {
        return viewers.get(rootid);
    }
    const root = document.getElementById(rootid);
    if (!root) {
        return null;
    }
    const viewer = new Viewer(root);
    viewers.set(rootid, viewer);
    viewer.start();
    return viewer;
};
