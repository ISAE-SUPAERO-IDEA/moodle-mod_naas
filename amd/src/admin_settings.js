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
 * Move administration-page descriptions into help buttons.
 *
 * Hover opens the note. Click pins it so links inside can be used.
 * Web links of the descriptions open in a new tab, so a form being filled in is not lost.
 *
 * @module     mod_naas/admin_settings
 * @copyright  2026 ISAE-SUPAERO (https://www.isae-supaero.fr/)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {number} Suffix of the next help panel id. */
let helpSeq = 1;

/**
 * @param {HTMLElement|null} node
 * @return {boolean}
 */
const hasText = (node) => !!(node && (node.textContent || '').replace(/\s+/g, ' ').trim());

/**
 * Make the web links of a description open in a new tab.
 *
 * @param {HTMLElement} node
 */
const openLinksInNewTab = (node) => {
    node.querySelectorAll('a[href]').forEach((link) => {
        if (link.protocol !== 'http:' && link.protocol !== 'https:') {
            return;
        }
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
    });
};

/**
 * @param {HTMLElement} source Description node moved into the panel.
 * @param {string} label Accessible name of the button.
 * @return {{wrap: HTMLElement, button: HTMLButtonElement, panel: HTMLElement, pinned: boolean}}
 */
const buildHelp = (source, label) => {
    const id = 'naas-admin-help-' + helpSeq;
    helpSeq += 1;

    const wrap = document.createElement('span');
    wrap.className = 'naas-help-wrap';

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'naas-help';
    button.setAttribute('aria-label', label);
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-controls', id);
    button.setAttribute('aria-pressed', 'false');
    button.innerHTML = '<span aria-hidden="true">?</span>';

    const panel = document.createElement('div');
    panel.id = id;
    panel.className = 'naas-help-panel';
    panel.hidden = true;
    source.classList.remove('mt-3');
    panel.appendChild(source);

    wrap.appendChild(button);
    wrap.appendChild(panel);
    return {wrap, button, panel, pinned: false};
};

/**
 * @param {string} label
 */
export const init = (label) => {
    const root = document.getElementById('adminsettings');
    if (!root || root.dataset.naasAdminHelp === '1') {
        return;
    }
    root.dataset.naasAdminHelp = '1';

    root.querySelectorAll('.formsettingheading, .form-description').forEach(openLinksInNewTab);

    /** @type {Array} */
    const controls = [];

    /**
     * @param {Object} current
     * @param {boolean} open
     */
    const setOpen = (current, open) => {
        current.panel.hidden = !open;
        current.button.setAttribute('aria-expanded', open ? 'true' : 'false');
        current.wrap.classList.toggle('is-open', open);
        if (!open) {
            current.pinned = false;
            current.button.setAttribute('aria-pressed', 'false');
        }
    };

    /**
     * @param {Object|null} except
     */
    const closeAll = (except) => {
        controls.forEach((current) => {
            if (current !== except) {
                setOpen(current, false);
            }
        });
    };

    /**
     * @param {HTMLElement} anchor Element the button sits next to.
     * @param {HTMLElement} source
     * @param {boolean} [inside] Place the button inside the anchor (section titles).
     */
    const attach = (anchor, source, inside = false) => {
        const current = buildHelp(source, label || 'More information');
        let closeTimer = 0;
        controls.push(current);
        if (inside) {
            anchor.appendChild(current.wrap);
        } else {
            anchor.insertAdjacentElement('afterend', current.wrap);
        }

        current.button.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            if (current.pinned) {
                setOpen(current, false);
                return;
            }
            closeAll(current);
            current.pinned = true;
            current.button.setAttribute('aria-pressed', 'true');
            setOpen(current, true);
        });

        current.wrap.addEventListener('mouseenter', () => {
            window.clearTimeout(closeTimer);
            if (current.panel.hidden) {
                closeAll(current);
                setOpen(current, true);
            }
        });

        current.wrap.addEventListener('mouseleave', () => {
            if (current.pinned) {
                return;
            }
            closeTimer = window.setTimeout(() => {
                setOpen(current, false);
            }, 180);
        });

        current.button.addEventListener('focus', () => {
            closeAll(current);
            setOpen(current, true);
        });

        current.wrap.addEventListener('focusout', (event) => {
            if (current.pinned || current.wrap.contains(event.relatedTarget)) {
                return;
            }
            setOpen(current, false);
        });

        current.button.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                setOpen(current, false);
                current.button.focus();
            }
        });
    };

    root.querySelectorAll('h3.main').forEach((heading) => {
        const box = heading.nextElementSibling;
        if (!box || !box.classList.contains('formsettingheading') || !hasText(box)) {
            return;
        }
        if (box.querySelector('strong')) {
            box.classList.add('naas-admin-warning');
            return;
        }
        attach(heading, box, true);
    });

    root.querySelectorAll('.form-item').forEach((row) => {
        const description = row.querySelector('.form-description');
        const title = row.querySelector('.form-label label, .form-label p');
        if (!description || !title) {
            return;
        }
        if (!hasText(description)) {
            description.remove();
            return;
        }
        attach(title, description);
    });

    document.addEventListener('click', (event) => {
        if (event.target.closest && event.target.closest('.naas-help-wrap')) {
            return;
        }
        closeAll(null);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeAll(null);
        }
    });
};
