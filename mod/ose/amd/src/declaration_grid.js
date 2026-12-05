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
 * Grille de la déclaration : chaque cellule quittée après modification est enregistrée par
 * la fonction externe mod_ose_save_line, avec les autres cellules modifiées de sa ligne. L'eqTD,
 * l'état de la ligne (même gabarit que la page), les compteurs des onglets et de l'en-tête sont
 * réaffichés ; l'état de la cellule (en cours, enregistrée, refusée) se voit et s'entend (zone
 * aria-live). Une valeur refusée reste dans la cellule, avec la raison du refus.
 *
 * Sans JavaScript, la grille s'enregistre par ses boutons : les règles sont les mêmes.
 *
 * @module     mod_ose/declaration_grid
 * @copyright  2026 Sébastien Lefebvre
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {getString} from 'core/str';
import {watchForm, resetFormDirtyState} from 'core_form/changechecker';

const SELECTORS = {
    row: '[data-ose-line]',
    field: '[data-ose-field]',
    cell: '[data-ose-cell]',
    cellError: '[data-ose-cell-error]',
    rowError: '[data-ose-row-error]',
    version: '[data-ose-version-input]',
    eqtd: '[data-ose-eqtd]',
    state: '[data-ose-state]',
    status: '[data-ose-grid-status]',
};

const STATES = ['ose-cell-saving', 'ose-cell-saved', 'ose-cell-failed'];

/** Lignes dont une modification n'est pas encore enregistrée. */
const unsaved = new Set();

/** Enregistrement en cours, par ligne : les envois d'une même ligne se suivent. */
const queues = new Map();

/**
 * Valeur d'un champ de la grille.
 *
 * @param {HTMLElement} field Champ.
 * @returns {string}
 */
const valueOf = (field) => field.value.trim();

/**
 * Marque l'état d'une cellule.
 *
 * @param {HTMLElement} field Champ de la cellule.
 * @param {string|null} state Classe d'état, ou rien.
 * @param {string} error Raison d'un refus.
 */
const setCellState = (field, state, error) => {
    const cell = field.closest(SELECTORS.cell);
    cell.classList.remove(...STATES, 'table-danger');
    if (state) {
        cell.classList.add(state);
    }
    if (state === 'ose-cell-failed') {
        cell.classList.add('table-danger');
    }
    field.setAttribute('aria-invalid', error ? 'true' : 'false');
    cell.querySelector(SELECTORS.cellError).textContent = error;
};

/**
 * Annonce un message dans la zone d'état.
 *
 * @param {HTMLElement} form Formulaire.
 * @param {string} message Message.
 */
const announce = (form, message) => {
    const status = form.querySelector(SELECTORS.status);
    status.textContent = '';
    // Un changement différé fait relire la zone même si le message est le même que le précédent.
    window.setTimeout(() => {
        status.textContent = message;
    }, 50);
};

/**
 * Met à jour les compteurs des onglets et de l'en-tête.
 *
 * @param {Object} response Réponse de mod_ose_save_line.
 */
const updateCounters = async(response) => {
    const byrubric = new Map(response.counts.map((count) => [count.rubric, count.toconfirm]));
    for (const badge of document.querySelectorAll('[data-ose-tab-count]')) {
        const count = byrubric.get(badge.dataset.oseTabCount) || 0;
        badge.textContent = await getString('tabtoconfirm', 'mod_ose', count);
        badge.classList.toggle('badge-warning', count > 0);
        badge.classList.toggle('badge-light', count === 0);
    }
    for (const counter of document.querySelectorAll('[data-ose-todo-count]')) {
        counter.textContent = String(response[counter.dataset.oseTodoCount]);
    }
};

/**
 * Applique la réponse du serveur à une ligne.
 *
 * @param {HTMLElement} form Formulaire.
 * @param {HTMLElement} row Ligne du tableau.
 * @param {HTMLElement[]} sent Champs envoyés.
 * @param {Object} response Réponse de mod_ose_save_line.
 */
const applyResponse = async(form, row, sent, response) => {
    const ref = row.querySelector('th').firstChild.textContent.trim();
    const errors = new Map(response.errors.map((error) => [error.field, error.message]));
    const current = new Map(response.values.map((value) => [value.field, value.value]));
    row.dataset.oseVersion = String(response.version);
    row.querySelector(SELECTORS.version).value = String(response.version);
    row.querySelector(SELECTORS.rowError).textContent = errors.get('_line') || '';

    for (const field of row.querySelectorAll(SELECTORS.field)) {
        const name = field.dataset.oseField;
        if (response.saved || response.stale) {
            // Enregistrée, ou modifiée ailleurs : la cellule montre la valeur qui est en base.
            if (current.has(name)) {
                field.value = current.get(name);
                field.dataset.oseSaved = current.get(name);
            }
        }
        if (sent.includes(field) || errors.has(name)) {
            if (response.saved) {
                setCellState(field, 'ose-cell-saved', '');
            } else {
                setCellState(field, 'ose-cell-failed', errors.get(name) || '');
            }
        }
    }
    row.querySelector(SELECTORS.eqtd).textContent = response.eqtd;
    const {html, js} = await Templates.renderForPromise('mod_ose/declaration_line_state', response.state);
    Templates.replaceNodeContents(row.querySelector(SELECTORS.state), html, js);
    row.classList.toggle('table-warning', response.status === 'incomplete');
    await updateCounters(response);

    if (response.saved) {
        unsaved.delete(row);
        announce(form, await getString('gridsavedline', 'mod_ose', ref));
    } else {
        unsaved.add(row);
        const reasons = response.errors.map((error) => error.message).join(' ');
        announce(form, await getString('gridfailedline', 'mod_ose', {ref: ref, reason: reasons}));
    }
    if (unsaved.size === 0) {
        resetFormDirtyState(form);
    }
};

/**
 * Enregistre les cellules modifiées d'une ligne.
 *
 * @param {HTMLElement} form Formulaire.
 * @param {HTMLElement} row Ligne du tableau.
 * @returns {Promise}
 */
const saveRow = async(form, row) => {
    const sent = Array.from(row.querySelectorAll(SELECTORS.field)).filter((field) => valueOf(field) !== field.dataset.oseSaved);
    if (sent.length === 0) {
        return;
    }
    sent.forEach((field) => setCellState(field, 'ose-cell-saving', ''));
    announce(form, await getString('gridsaving', 'mod_ose'));
    try {
        const response = await Ajax.call([{
            methodname: 'mod_ose_save_line',
            args: {
                cmid: Number(form.dataset.cmid),
                lineid: Number(row.dataset.oseLine),
                version: Number(row.dataset.oseVersion),
                values: sent.map((field) => ({field: field.dataset.oseField, value: valueOf(field)})),
            },
        }])[0];
        await applyResponse(form, row, sent, response);
    } catch (error) {
        // Le réseau ou le serveur ont échoué : la valeur reste saisie, la raison est dite.
        unsaved.add(row);
        const reason = error.message || error.error || '';
        sent.forEach((field) => setCellState(field, 'ose-cell-failed', reason));
        announce(form, await getString('gridfailedline', 'mod_ose', {ref: row.dataset.oseLine, reason: reason}));
        Notification.exception(error);
    }
};

/**
 * Met un enregistrement de ligne à la suite des précédents.
 *
 * @param {HTMLElement} form Formulaire.
 * @param {HTMLElement} row Ligne du tableau.
 */
const queueSave = (form, row) => {
    const previous = queues.get(row) || Promise.resolve();
    const next = previous.then(() => saveRow(form, row)).catch(Notification.exception);
    queues.set(row, next);
};

/**
 * Active l'enregistrement cellule par cellule.
 *
 * @param {string} selector Sélecteur du formulaire de la grille.
 */
export const init = (selector) => {
    const form = document.querySelector(selector);
    if (!form || form.dataset.oseGridReady) {
        return;
    }
    form.dataset.oseGridReady = '1';
    form.querySelectorAll(SELECTORS.field).forEach((field) => {
        field.dataset.oseSaved = valueOf(field);
    });
    // Quitter la page avec des modifications non enregistrées est signalé.
    watchForm(form);
    // L'événement change suit la sortie d'un champ modifié, et chaque choix dans une liste.
    form.addEventListener('change', (e) => {
        const field = e.target.closest(SELECTORS.field);
        if (field) {
            unsaved.add(field.closest(SELECTORS.row));
            queueSave(form, field.closest(SELECTORS.row));
        }
    });
};
