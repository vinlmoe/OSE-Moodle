<?php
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

namespace mod_ose\form;

/**
 * Lecture, pendant la validation d'un formulaire, du fichier déposé dans un sélecteur de fichier.
 *
 * Les méthodes get_new_filename() et get_file_content() de moodleform attendent que le formulaire
 * soit validé : les appeler depuis validation() relance la validation sans fin. Le fichier est
 * donc lu directement dans la zone de brouillon de l'utilisateur.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait reads_draft_file {
    /**
     * Fichier déposé dans une zone de brouillon.
     *
     * @param int $draftitemid Identifiant de la zone, tel qu'envoyé par le sélecteur de fichier.
     * @return \stored_file|null Le fichier, ou nul si rien n'a été déposé.
     */
    protected function draft_file(int $draftitemid): ?\stored_file {
        global $USER;

        if (!$draftitemid) {
            return null;
        }
        $files = get_file_storage()->get_area_files(
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            $draftitemid,
            'id DESC',
            false
        );
        return $files ? reset($files) : null;
    }
}
