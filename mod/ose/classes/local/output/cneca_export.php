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

namespace mod_ose\local\output;

use mod_ose\local\calc\campaign_calculator;
use mod_ose\local\campaign_manager;
use mod_ose\local\prefill\settings;

/**
 * Exports groupés du tableau CNECA, pour un département ou pour l'établissement : l'extrait xlsx
 * (une ligne par agent et par cellule non nulle) et l'archive des tableaux conformes.
 *
 * Les agents sont parcourus un à un : la mémoire ne dépend pas de leur nombre.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cneca_export {
    /**
     * Agents concernés par le tableau CNECA.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $deptid Département, 0 pour tous.
     * @return array [settings, agents].
     */
    private static function agents(\stdClass $campaign, int $deptid): array {
        $settings = settings::of_record((int) $campaign->id);
        $agents = array_filter(bilan::agents((int) $campaign->id, ['deptid' => $deptid]), static function ($agent) use ($settings) {
            return cneca::applies($settings, $agent);
        });
        return [$settings, $agents];
    }

    /**
     * Écrit l'extrait xlsx.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $deptid Département, 0 pour tous.
     * @param string $path Fichier à écrire.
     * @return int Nombre d'agents.
     */
    public static function xlsx(\stdClass $campaign, int $deptid, string $path): int {
        [$settings, $agents] = self::agents($campaign, $deptid);
        $calculator = new campaign_calculator($settings);
        $structure = cneca::structure($settings);
        $writer = new xlsx_stream($path);
        $writer->sheet(get_string('cneca', 'mod_ose'), [
            get_string('lastname'), get_string('firstname'), get_string('agenthrid', 'mod_ose'),
            get_string('department', 'mod_ose'), get_string('agentstatus', 'mod_ose'), get_string('cnecaactivity', 'mod_ose'),
            get_string('cnecarowid', 'mod_ose'), get_string('cnecacolumn', 'mod_ose'), get_string('cnecacolumnid', 'mod_ose'),
            get_string('bilaneqtd', 'mod_ose'),
        ]);
        foreach ($agents as $agent) {
            $table = cneca::for_agent($agent, $calculator);
            foreach ($structure['rows'] as $row => [$label]) {
                foreach ($structure['columns'] as $column => $columnlabel) {
                    $value = $table['cells'][$row][$column];
                    if ($value->is_zero()) {
                        continue;
                    }
                    $writer->row([(string) $agent->lastname, (string) $agent->firstname, (string) $agent->hrid,
                        (string) ($agent->deptname ?? ''), (string) $agent->status, $label, $row, $columnlabel, $column,
                        round($value->round(1)->to_float(), 1)]);
                }
            }
            unset($table);
        }
        $writer->close();
        return count($agents);
    }

    /**
     * Écrit l'archive des tableaux conformes : chaque tableau est versé dans le zip avec son
     * édition (code de vérification). Une édition déjà faite pour les mêmes chiffres est reprise :
     * relancer l'archive ne multiplie pas les éditions, et les codes déjà remis restent ceux du PDF.
     *
     * @param \stdClass $campaign Campagne.
     * @param int $deptid Département, 0 pour tous.
     * @param string $path Fichier à écrire.
     * @param int $userid Auteur des éditions.
     * @return int Nombre d'agents.
     */
    public static function archive(\stdClass $campaign, int $deptid, string $path, int $userid): int {
        [$settings, $agents] = self::agents($campaign, $deptid);
        $calculator = new campaign_calculator($settings);
        $context = campaign_manager::context((int) $campaign->oseid);
        $storage = get_file_storage();
        $files = [];
        foreach ($agents as $agent) {
            $edition = annual_extract::edition($campaign, $agent, cneca::for_agent($agent, $calculator), $userid);
            $file = self::edition_file($storage, $context, $edition);
            if (!$file) {
                // Le PDF d'une édition reprise a disparu (purge manuelle) : on en édite une neuve.
                $file = self::edition_file($storage, $context, cneca::issue($campaign, $agent, $userid));
            }
            if ($file) {
                $name = $file->get_filename();
                if (isset($files[$name])) {
                    $name = pathinfo($name, PATHINFO_FILENAME) . '-' . $agent->id . '.pdf';
                }
                $files[$name] = $file;
            }
        }
        if (!$files) {
            // Une archive vide reste un fichier valide.
            $zip = new \ZipArchive();
            $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $zip->addEmptyDir('.');
            $zip->close();
            if (!file_exists($path)) {
                file_put_contents($path, "PK\x05\x06" . str_repeat("\0", 18));
            }
            return 0;
        }
        get_file_packer('application/zip')->archive_to_pathname($files, $path);
        return count($agents);
    }

    /**
     * PDF conservé d'une édition. Il est cherché par son numéro d'édition et non par son nom :
     * l'agent a pu être renommé depuis l'édition reprise.
     *
     * @param \file_storage $storage Stockage des fichiers.
     * @param \context $context Contexte du module.
     * @param \stdClass $edition Édition.
     * @return \stored_file|null
     */
    private static function edition_file(\file_storage $storage, \context $context, \stdClass $edition): ?\stored_file {
        $files = $storage->get_area_files($context->id, 'mod_ose', cneca::AREA, (int) $edition->id, 'id', false);
        return $files ? reset($files) : null;
    }
}
