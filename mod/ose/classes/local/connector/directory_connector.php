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

namespace mod_ose\local\connector;

use mod_ose\local\import\table_reader;

/**
 * Connecteur de l'annuaire. Les comptes Moodle donnent déjà l'identité et le courriel ; les
 * données RH viennent de l'import par fichier, sauf si l'établissement branche ici un export
 * automatisé (directory_client). Ce connecteur ne crée pas de lot : ses lignes sont celles de
 * l'import du SLE et passent par le même aperçu.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class directory_connector implements connector {
    /** @var directory_client|null Client de l'export RH. */
    private $client;

    /**
     * Constructeur.
     *
     * @param directory_client|null $client Client ; à défaut, celui que nomme le réglage du module.
     */
    public function __construct(?directory_client $client = null) {
        $class = trim((string) get_config('mod_ose', 'directoryclient'));
        if ($client === null && $class !== '' && class_exists($class) && is_subclass_of($class, directory_client::class)) {
            $client = new $class();
        }
        $this->client = $client;
    }

    /**
     * Nom technique du connecteur.
     *
     * @return string
     */
    public function name(): string {
        return 'directory';
    }

    /**
     * Ce connecteur ne crée pas de lot de source.
     *
     * @return string|null
     */
    public function source_type(): ?string {
        return null;
    }

    /**
     * Vrai si un export automatisé est branché.
     *
     * @return bool
     */
    public function is_configured(): bool {
        return $this->client !== null;
    }

    /**
     * Vérifie que l'export répond.
     *
     * @return string
     */
    public function test_connection(): string {
        if ($this->client === null) {
            throw new connector_exception('notconfigured');
        }
        return $this->client->ping();
    }

    /**
     * Demande l'export RH.
     *
     * @param \stdClass $campaign Campagne.
     * @return string
     */
    public function fetch(\stdClass $campaign): string {
        if ($this->client === null) {
            throw new connector_exception('notconfigured');
        }
        return $this->client->export($campaign);
    }

    /**
     * Lit l'export comme un fichier déposé : intitulés et lignes, prêts pour l'aperçu de l'import du SLE.
     *
     * @param string $raw Export brut.
     * @param \stdClass $campaign Campagne.
     * @return array ['headers' => string[], 'rows' => array].
     */
    public function map(string $raw, \stdClass $campaign): array {
        $table = table_reader::read_text($raw);
        if (empty($table['headers'])) {
            throw new connector_exception('invalid');
        }
        return $table;
    }
}
