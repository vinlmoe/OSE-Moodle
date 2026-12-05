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
 * Recopie de la ligne du dessus dans la grille de saisie.
 *
 * Le bouton « Recopier » d'une ligne remplit sur place ses cellules vides avec celles de la ligne
 * du dessus, sans rien écraser ; pour la première ligne d'une page, la ligne du dessus est sur la
 * page précédente : le formulaire est envoyé et le serveur fait la même chose. Ctrl+D (Cmd+D)
 * dans une cellule y recopie la cellule du dessus, comme dans un tableur.
 *
 * @module     mod_ose/grid_fill
 * @copyright  2026 Sébastien Lefebvre
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {
    var status = null;

    /**
     * Champ d'une cellule : « hours » pour « f_hours[12] ».
     *
     * @param {HTMLElement} control
     * @return {String|null}
     */
    var field = function(control) {
        var match = /^f_([a-z0-9_]+)\[\d+\]$/.exec(control.name || '');
        return match ? match[1] : null;
    };

    /**
     * Cellules d'une ligne, par champ.
     *
     * @param {HTMLElement} row
     * @return {Object}
     */
    var controls = function(row) {
        var found = {};
        row.querySelectorAll('input[name^="f_"], select[name^="f_"]').forEach(function(control) {
            var name = field(control);
            if (name) {
                found[name] = control;
            }
        });
        return found;
    };

    /**
     * Ligne de saisie au-dessus, en passant les lignes de remarques.
     *
     * @param {HTMLElement} row
     * @return {HTMLElement|null}
     */
    var above = function(row) {
        var previous = row.previousElementSibling;
        while (previous && !previous.hasAttribute('data-ose-row')) {
            previous = previous.previousElementSibling;
        }
        return previous;
    };

    /**
     * Donne une valeur à une cellule et prévient les autres scripts.
     *
     * @param {HTMLElement} control
     * @param {String} value
     * @return {Boolean} Vrai si la valeur a été prise.
     */
    var set = function(control, value) {
        if (control.tagName === 'SELECT' && !Array.prototype.some.call(control.options, function(option) {
            return option.value === value;
        })) {
            return false;
        }
        control.value = value;
        control.dispatchEvent(new Event('input', {bubbles: true}));
        control.dispatchEvent(new Event('change', {bubbles: true}));
        return true;
    };

    /**
     * Annonce aux lecteurs d'écran.
     *
     * @param {String} text
     */
    var announce = function(text) {
        if (status) {
            status.textContent = '';
            window.setTimeout(function() {
                status.textContent = text;
            }, 50);
        }
    };

    /**
     * Remplit les cellules vides d'une ligne avec la ligne du dessus.
     *
     * @param {HTMLElement} row
     * @param {HTMLElement} source
     * @return {Number} Cellules remplies.
     */
    var fillRow = function(row, source) {
        var from = controls(source);
        var to = controls(row);
        var filled = 0;
        Object.keys(to).forEach(function(name) {
            var target = to[name];
            var empty = target.tagName === 'SELECT' ? target.value === '' : target.value.trim() === '';
            if (empty && from[name] && from[name].value.trim() !== '' && set(target, from[name].value)) {
                filled++;
            }
        });
        return filled;
    };

    return {
        /**
         * Branche le bouton « Recopier » et Ctrl+D sur les grilles de la page.
         *
         * @param {String} copied Message annoncé après une recopie ({$a} : nombre de cellules).
         */
        init: function(copied) {
            var grids = document.querySelectorAll('table.ose-grid');
            if (!grids.length) {
                return;
            }
            status = document.createElement('div');
            status.className = 'sr-only';
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            grids[0].parentNode.appendChild(status);

            grids.forEach(function(grid) {
                grid.addEventListener('click', function(event) {
                    var button = event.target.closest('[data-ose-copyabove]');
                    if (!button) {
                        return;
                    }
                    var row = button.closest('tr[data-ose-row]');
                    var source = row ? above(row) : null;
                    if (!source) {
                        // Ligne du dessus sur la page précédente : le serveur s'en charge.
                        return;
                    }
                    event.preventDefault();
                    announce(copied.replace('{$a}', fillRow(row, source)));
                    var first = row.querySelector('input[name^="f_"], select[name^="f_"]');
                    if (first) {
                        first.focus();
                    }
                });
                grid.addEventListener('keydown', function(event) {
                    if (!(event.ctrlKey || event.metaKey) || event.shiftKey || event.altKey || event.key.toLowerCase() !== 'd') {
                        return;
                    }
                    var name = field(event.target);
                    var row = event.target.closest('tr[data-ose-row]');
                    var source = name && row ? above(row) : null;
                    var from = source ? controls(source)[name] : null;
                    if (!from) {
                        return;
                    }
                    event.preventDefault();
                    if (set(event.target, from.value)) {
                        announce(copied.replace('{$a}', 1));
                    }
                });
            });
        }
    };
});
