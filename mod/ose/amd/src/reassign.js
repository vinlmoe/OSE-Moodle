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
 * Aides à la sélection de la page de réattribution : nombre de lignes cochées, cases grisées
 * quand le choix porte sur toutes les lignes trouvées.
 *
 * @module     mod_ose/reassign
 * @copyright  2026 Sébastien Lefebvre
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/str'], function(Str) {
    return {
        /**
         * Active les aides.
         */
        init: function() {
            var counter = document.querySelector('[data-ose-selected-count]');
            if (!counter) {
                return;
            }
            var boxes = function() {
                return document.querySelectorAll('input[name="lineids[]"]');
            };
            var all = document.getElementById('ose-reassign-scope-all');
            var refresh = function() {
                var checked = Array.prototype.filter.call(boxes(), function(box) {
                    return box.checked;
                }).length;
                var everything = all && all.checked;
                Array.prototype.forEach.call(boxes(), function(box) {
                    box.disabled = everything;
                });
                Str.get_string('reassignselected', 'mod_ose', checked).then(function(text) {
                    counter.textContent = text;
                    counter.hidden = everything || checked === 0;
                    return text;
                }).catch(function() {
                    counter.hidden = true;
                });
            };
            document.addEventListener('change', function(e) {
                if (e.target.matches('input[name="lineids[]"], input[data-toggle="master"], input[name="scope"]')) {
                    refresh();
                }
            });
            refresh();
        }
    };
});
