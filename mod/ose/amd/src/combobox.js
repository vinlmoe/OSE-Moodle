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
 * Listes déroulantes filtrées pour les cellules de la grille de saisie.
 *
 * Chaque champ marqué data-ose-combo="<id de datalist>" devient une zone de liste modifiable
 * (rôle ARIA combobox) : la saisie filtre les valeurs, sans tenir compte des accents ni de la
 * casse ; flèches, Entrée et Échap au clavier. Avec data-ose-separator, plusieurs valeurs se
 * suivent dans la cellule : le choix remplace le dernier morceau. Sans JavaScript, la datalist
 * d'origine reste l'aide à la saisie.
 *
 * @module     mod_ose/combobox
 * @copyright  2026 Sébastien Lefebvre
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {
    var MAXOPTIONS = 50;
    var lists = {};
    var listbox = null;
    var status = null;
    var current = null;
    var active = -1;
    var shown = [];
    var strings = {};

    /**
     * Texte comparable : minuscules, sans accents.
     *
     * @param {String} text
     * @return {String}
     */
    var fold = function(text) {
        return String(text).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    };

    /**
     * Valeurs d'une datalist, lues une fois.
     *
     * @param {String} id
     * @return {String[]}
     */
    var values = function(id) {
        if (!lists[id]) {
            var datalist = document.getElementById(id);
            lists[id] = datalist ? Array.prototype.map.call(datalist.options, function(option) {
                return option.value;
            }) : [];
        }
        return lists[id];
    };

    /**
     * Morceau en cours de saisie, après le dernier séparateur.
     *
     * @param {HTMLInputElement} input
     * @return {String}
     */
    var token = function(input) {
        var separator = input.dataset.oseSeparator;
        if (!separator) {
            return input.value;
        }
        var parts = input.value.split(separator);
        return parts[parts.length - 1];
    };

    var close = function() {
        if (current) {
            current.setAttribute('aria-expanded', 'false');
            current.removeAttribute('aria-activedescendant');
        }
        listbox.hidden = true;
        active = -1;
        shown = [];
    };

    var place = function() {
        var rect = current.getBoundingClientRect();
        listbox.style.left = (rect.left + window.scrollX) + 'px';
        listbox.style.top = (rect.bottom + window.scrollY) + 'px';
        listbox.style.minWidth = rect.width + 'px';
    };

    var highlight = function(index) {
        var options = listbox.querySelectorAll('[role="option"]');
        active = index;
        Array.prototype.forEach.call(options, function(option, i) {
            var selected = i === index;
            option.setAttribute('aria-selected', selected ? 'true' : 'false');
            option.classList.toggle('active', selected);
            if (selected) {
                current.setAttribute('aria-activedescendant', option.id);
                option.scrollIntoView({block: 'nearest'});
            }
        });
    };

    /**
     * Affiche les valeurs qui contiennent le morceau saisi.
     *
     * @param {HTMLInputElement} input
     */
    var open = function(input) {
        current = input;
        var typed = fold(token(input));
        var done = input.dataset.oseSeparator ? input.value.split(input.dataset.oseSeparator).map(fold) : [];
        var all = values(input.dataset.oseCombo).filter(function(value) {
            var folded = fold(value);
            return folded.indexOf(typed) !== -1 && (typed === folded || done.indexOf(folded) === -1);
        });
        shown = all.slice(0, MAXOPTIONS);
        listbox.innerHTML = '';
        shown.forEach(function(value, i) {
            var option = document.createElement('li');
            option.id = 'ose-combo-option-' + i;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.className = 'dropdown-item';
            option.textContent = value;
            option.dataset.index = i;
            listbox.appendChild(option);
        });
        status.textContent = shown.length ? strings.count.replace('{$a}', all.length) : strings.none;
        if (!shown.length) {
            close();
            return;
        }
        place();
        listbox.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        active = -1;
    };

    /**
     * Met la valeur choisie à la place du morceau saisi.
     *
     * @param {Number} index
     */
    var choose = function(index) {
        var value = shown[index];
        var input = current;
        var separator = input.dataset.oseSeparator;
        if (separator) {
            var joiner = separator === ',' ? ', ' : separator;
            var parts = input.value.split(separator).map(function(part) {
                return part.trim();
            });
            parts[parts.length - 1] = value;
            input.value = parts.filter(function(part, i) {
                return part !== '' || i === parts.length - 1;
            }).join(joiner);
        } else {
            input.value = value;
        }
        input.dispatchEvent(new Event('change', {bubbles: true}));
        close();
        input.focus();
    };

    var setup = function(input) {
        input.removeAttribute('list');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', listbox.id);
        input.setAttribute('autocomplete', 'off');
    };

    return {
        /**
         * Active les listes de la page.
         *
         * @param {Object} labels {count: '{$a} suggestions', none: 'No suggestion'}
         */
        init: function(labels) {
            strings = labels;
            listbox = document.createElement('ul');
            listbox.id = 'ose-combo-listbox';
            listbox.setAttribute('role', 'listbox');
            listbox.className = 'dropdown-menu show ose-combo-listbox';
            listbox.style.position = 'absolute';
            listbox.style.maxHeight = '16rem';
            listbox.style.overflowY = 'auto';
            listbox.style.zIndex = 1060;
            listbox.hidden = true;
            document.body.appendChild(listbox);
            status = document.createElement('div');
            status.className = 'sr-only';
            status.setAttribute('aria-live', 'polite');
            document.body.appendChild(status);

            document.querySelectorAll('input[data-ose-combo]').forEach(setup);

            document.addEventListener('focusin', function(e) {
                if (e.target.matches && e.target.matches('input[data-ose-combo]')) {
                    open(e.target);
                }
            });
            document.addEventListener('input', function(e) {
                if (e.target.matches && e.target.matches('input[data-ose-combo]')) {
                    open(e.target);
                }
            });
            document.addEventListener('focusout', function(e) {
                if (e.target === current) {
                    close();
                }
            });
            document.addEventListener('keydown', function(e) {
                if (!e.target.matches || !e.target.matches('input[data-ose-combo]')) {
                    return;
                }
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    if (listbox.hidden) {
                        open(e.target);
                    }
                    if (shown.length) {
                        var step = e.key === 'ArrowDown' ? 1 : -1;
                        highlight((active + step + shown.length) % shown.length);
                    }
                    e.preventDefault();
                } else if (e.key === 'Enter' && !listbox.hidden && active >= 0) {
                    // Entrée choisit la valeur sans envoyer le formulaire.
                    e.preventDefault();
                    choose(active);
                } else if (e.key === 'Escape' && !listbox.hidden) {
                    e.preventDefault();
                    close();
                }
            });
            listbox.addEventListener('mousedown', function(e) {
                // Garde le focus dans la cellule pendant le clic.
                e.preventDefault();
                var option = e.target.closest('[role="option"]');
                if (option) {
                    choose(parseInt(option.dataset.index, 10));
                }
            });
            window.addEventListener('resize', function() {
                if (!listbox.hidden) {
                    place();
                }
            });
            document.addEventListener('scroll', function() {
                if (!listbox.hidden) {
                    place();
                }
            }, true);
        }
    };
});
