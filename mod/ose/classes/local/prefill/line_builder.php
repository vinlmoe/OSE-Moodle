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

namespace mod_ose\local\prefill;

use mod_ose\local\activity\council_manager;
use mod_ose\local\matching\name_matcher;
use mod_ose\local\source\analyser;

/**
 * Traduit une ligne de source acceptée en lignes de rubrique préremplies.
 *
 * Seuls les identifiants des rubriques et de leurs champs figurent ici ; les valeurs (réalisé
 * par défaut, contexte par défaut, contextes de la formation continue, durée de déplacement…)
 * sont lues dans le paramétrage de la campagne.
 *
 * @package   mod_ose
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class line_builder {
    /** Rubrique des cours de l'établissement. */
    const TEACHING = 'enseignement';
    /** Rubrique des cours de formation continue. */
    const CONTINUING = 'fc_chels';
    /** Rubrique des réunions. */
    const MEETINGS = 'reunions';
    /** Rubrique de l'encadrement. */
    const SUPERVISION = 'encadrement';
    /** Rubrique de la coordination. */
    const COORDINATION = 'coordination';
    /** Rubrique des visites. */
    const VISITS = 'visites';
    /** Rubrique des missions. */
    const MISSIONS = 'missions';
    /** Rubrique des publications. */
    const PUBLICATIONS = 'publications';
    /** Rubriques reprises de la déclaration validée de la campagne précédente. */
    const FROM_PREVIOUS = ['coordination', 'visites', 'formations', 'expertises'];

    /** Préfixe des identifiants de ligne, par rubrique. */
    const PREFIXES = [
        'enseignement' => 'COURS',
        'fc_chels' => 'COURS',
        'reunions' => 'REU',
        'encadrement' => 'ENC',
        'coordination' => 'MOD',
        'visites' => 'VIS',
        'missions' => 'MIS',
        'publications' => 'PUB',
        'formations' => 'FOR',
        'expertises' => 'EXP',
        'innovation' => 'INN',
    ];

    /** Signalement : séance à plusieurs enseignants. */
    const FLAG_MULTIPLE = 'multiple';
    /** Signalement : ligne hors de la période de la campagne. */
    const FLAG_OUTOFPERIOD = 'outofperiod';
    /** Signalement : séances qui se chevauchent. */
    const FLAG_OVERLAP = 'overlap';
    /** Signalement : membre d'un groupe de travail sans réunion attribuée. */
    const FLAG_NOMEETING = 'nomeeting';
    /** Signalement : ligne reprise de la campagne précédente. */
    const FLAG_PREVIOUS = 'previous';
    /** Signalement : ligne créée ou modifiée par un arbitrage du validateur. */
    const FLAG_ARBITRATED = 'arbitrated';
    /** Signalement : preuve versée par un déposant (attestation de formation S13). */
    const FLAG_PROOF = 'proof';
    /** Ligne du prévisionnel amont validé. */
    const FLAG_PLAN = 'plan';
    /** Ligne prévue qu'aucune source n'a retrouvée, alors qu'une source alimente la rubrique. */
    const FLAG_PLANMISSING = 'planmissing';

    /** @var settings Paramétrage. */
    private $settings;

    /** @var array Mandats des conseils du module (council_manager::index()). */
    private $councils = [];

    /**
     * Constructeur.
     *
     * @param settings $settings Paramétrage de la campagne.
     */
    public function __construct(settings $settings) {
        $this->settings = $settings;
    }

    /**
     * Mandats des conseils : ils donnent son statut à une réunion qui n'en porte pas.
     *
     * @param array $index Index de council_manager::index().
     */
    public function set_councils(array $index): void {
        $this->councils = $index;
    }

    /**
     * Vrai si l'agent figure parmi les membres d'un conseil de ce nom, quel que soit son mandat.
     *
     * @param string $instance Intitulé de l'instance.
     * @param int $agentid Agent.
     * @return bool
     */
    public function council_member(string $instance, int $agentid): bool {
        return !empty($this->councils[self::normalise($instance)][$agentid]);
    }

    /**
     * Statut en réunion : celui de la source s'il y en a un, sinon celui du mandat que l'agent
     * détient dans l'instance à la date de la réunion.
     *
     * @param string $status Statut lu dans la source.
     * @param string $instance Instance.
     * @param string $date Date (AAAA-MM-JJ), vide si inconnue.
     * @param \stdClass $agent Agent.
     * @return string
     */
    private function meeting_status(string $status, string $instance, string $date, \stdClass $agent): string {
        if ($status !== '' || empty($agent->id)) {
            return $status;
        }
        return council_manager::status($this->councils, $instance, (int) $agent->id, $date);
    }

    /**
     * Préfixe des identifiants d'une rubrique : celui du paramétrage s'il en donne un.
     *
     * @param string $rubricid Rubrique.
     * @return string
     */
    public function prefix(string $rubricid): string {
        $rubric = $this->settings->rubric($rubricid);
        if ($rubric && !empty($rubric['prefix'])) {
            return \core_text::strtoupper(clean_param((string) $rubric['prefix'], PARAM_ALPHANUM));
        }
        return self::PREFIXES[$rubricid] ?? \core_text::strtoupper(substr(clean_param($rubricid, PARAM_ALPHA), 0, 3));
    }

    /**
     * Clé d'origine d'une ligne de source : source, ligne et agent.
     *
     * @param \stdClass $line Ligne de ose_source_line.
     * @param int $sourcedefid Source attendue.
     * @return string
     */
    public static function source_key(\stdClass $line, int $sourcedefid): string {
        $data = (array) json_decode((string) $line->data, true);
        return $line->sourcetype . ':' . $sourcedefid . ':' . analyser::line_key($data, (string) $line->rawname) . ':'
            . (int) $line->agentid;
    }

    /**
     * Lignes préremplies tirées d'une ligne de source.
     *
     * @param \stdClass $line Ligne de ose_source_line, attribuée à un agent.
     * @param int $sourcedefid Source attendue.
     * @param \stdClass $agent Agent.
     * @return array Liste de [rubric, sourcekey, data, flags, info].
     */
    public function from_source(\stdClass $line, int $sourcedefid, \stdClass $agent): array {
        if (!in_array($line->status, [analyser::STATUS_OK, analyser::STATUS_ANOMALY], true)) {
            return [];
        }
        $data = (array) json_decode((string) $line->data, true);
        $value = static function (string $name) use ($data): string {
            return trim((string) ($data[$name] ?? ''));
        };
        $date = $line->nodate || !$line->linedate ? '' : date('Y-m-d', (int) $line->linedate);
        $flags = [];
        if ($line->cointervention) {
            $flags[] = self::FLAG_MULTIPLE;
        }
        if ($line->outofperiod) {
            $flags[] = self::FLAG_OUTOFPERIOD;
        }
        $items = [];
        switch ($line->sourcetype) {
            case 'S1':
                $items[] = $this->course([
                    'cursus' => $value('cursus'), 'module' => $value('module'), 'intitule' => $value('title'),
                    'date' => $date, 'heures' => $value('hours'), 'type_heure' => $value('hourtype'),
                    'contexte' => $value('context'), 'heures_deplacement' => $value('travelhours'),
                    'commentaire' => $value('comment'),
                ], $flags, []);
                break;
            case 'S2':
                $items[] = $this->course([
                    'intitule' => $value('activity'), 'date' => $date, 'heures' => $value('hours'),
                    'type_heure' => $value('hourtype'),
                ], $flags, ['service' => $value('service')]);
                break;
            case 'S3':
                $items[] = [self::CONTINUING, $this->continuing([
                    'formation' => $value('training'), 'intitule' => $value('title'), 'date' => $date,
                    'heures' => $value('hours'), 'type_heure' => $value('hourtype'), 'financeur' => $value('funder'),
                    'contexte' => in_array($value('funder'), $this->settings->list('contextes'), true)
                        ? $value('funder') : (string) ($this->settings->list('contextes_fc')[0] ?? ''),
                    'remuneree' => $this->yes_no($value('paidelsewhere')),
                ]), $flags, []];
                break;
            case 'C1':
                if ($value('retained') === '0' || $value('counted') !== '1' || $value('excluded') !== '') {
                    return [];
                }
                $teachers = name_matcher::split($value('teacher'));
                if (count($teachers) > 1 && !in_array(self::FLAG_MULTIPLE, $flags, true)) {
                    $flags[] = self::FLAG_MULTIPLE;
                }
                $items[] = $this->course([
                    'cursus' => $value('cursus'), 'intitule' => $value('subject'), 'date' => $value('date') ?: $date,
                    'heures' => $value('hours'), 'type_heure' => $value('hourtype'), 'contexte' => $value('context'),
                ], $flags, ['slot' => $value('slot'), 'room' => $value('room'), 'teachers' => implode(', ', $teachers)]);
                break;
            case 'S4':
            case 'S5':
                $items[] = [self::SUPERVISION, [
                    'type_encadrement' => $value('supervisiontype'), 'etudiant' => $value('student'),
                    'titre' => $value('title'), 'date' => $date, 'nombre' => $value('count'),
                    'realise' => $this->settings->text('realise_defaut'),
                ], $flags, []];
                break;
            case 'C3':
            case 'C4':
                $items[] = [self::SUPERVISION, [
                    'type_encadrement' => $value('supervisiontype'), 'etudiant' => $value('student'),
                    'titre' => $value('title'), 'date' => $value('date'), 'nombre' => '1',
                    'realise' => $this->settings->text('realise_defaut'),
                ], $flags, []];
                break;
            case 'S8':
                $items[] = [self::MEETINGS, $this->meeting(
                    $value('meeting'),
                    $date,
                    $value('place'),
                    $value('duration'),
                    $value('presence'),
                    $this->meeting_status('', $value('meeting'), $date, $agent),
                    (string) $agent->campus
                ), $flags, []];
                break;
            case 'S12':
                $flags[] = self::FLAG_NOMEETING;
                $items[] = [self::MEETINGS, $this->meeting(
                    $value('group'),
                    $date,
                    '',
                    $value('duration'),
                    $value('presence'),
                    $this->meeting_status('', $value('group'), $date, $agent),
                    (string) $agent->campus
                ), $flags, []];
                break;
            case 'S9':
                $items[] = [self::COORDINATION, [
                    'module' => $value('module'), 'annee' => $value('year'), 'semestre' => $value('semester'),
                    'heures_etudiantes' => $value('studenthours'), 'realise' => $this->settings->text('realise_defaut'),
                ], $flags, []];
                break;
            case 'S10':
            case 'C5':
                $items[] = [self::MISSIONS, ['mission' => $value('mission'), 'eqtd' => $value('eqtd')], $flags,
                    $value('comment') !== '' ? ['comment' => $value('comment')] : []];
                break;
            case 'S11':
                $items[] = [self::VISITS, [
                    'cursus' => $value('cursus'), 'module' => $value('module'), 'intitule' => $value('title'),
                    'date' => $date, 'demi_journees' => $value('halfdays'),
                    'realise' => $this->settings->text('realise_defaut'),
                ], $flags, []];
                break;
            case 'S13':
                $flags[] = self::FLAG_PROOF;
                $items[] = [$this->settings->text('rubrique_formations') ?: 'formations', $this->training(
                    $value('training'),
                    $date,
                    $value('hours'),
                    $value('title')
                ), $flags, []];
                break;
            case 'C2':
                $parts = array_filter([$value('authors'), $value('title'), $value('journal'), $value('year')], 'strlen');
                $reference = implode('. ', $parts) . ($value('doi') !== '' ? ' (doi:' . $value('doi') . ')' : '');
                $items[] = [self::PUBLICATIONS, ['reference' => $reference, 'annee' => $value('year')], $flags,
                    ['halid' => $value('halid')]];
                break;
        }
        $key = self::source_key($line, $sourcedefid);
        $result = [];
        foreach ($items as $index => [$rubric, $fields, $itemflags, $info]) {
            $result[] = [$rubric, $key . ($index ? '#' . $index : ''), $fields, $itemflags, $info];
        }
        return $result;
    }

    /**
     * Réunions d'un membre d'instance (composition S7 ou conseils du module C6) : une par séance
     * du calendrier (S6).
     *
     * @param \stdClass $member Ligne de composition, attribuée à un agent.
     * @param int $sourcedefid Source de la composition.
     * @param \stdClass[] $sessions Lignes du calendrier de la même instance.
     * @param \stdClass $agent Agent.
     * @return array Liste de [rubric, sourcekey, data, flags, info].
     */
    public function from_membership(\stdClass $member, int $sourcedefid, array $sessions, \stdClass $agent): array {
        if (!in_array($member->status, [analyser::STATUS_OK, analyser::STATUS_ANOMALY], true)) {
            return [];
        }
        $data = (array) json_decode((string) $member->data, true);
        $campus = trim((string) ($data['campus'] ?? '')) ?: (string) $agent->campus;
        $result = [];
        // Un membre versé par le module (C6) ne siège qu'aux séances de son mandat.
        $start = trim((string) ($data['mandatestart'] ?? ''));
        $end = trim((string) ($data['mandateend'] ?? ''));
        foreach ($sessions as $session) {
            $calendar = (array) json_decode((string) $session->data, true);
            $date = $session->nodate || !$session->linedate ? '' : date('Y-m-d', (int) $session->linedate);
            if (!council_manager::covers($start, $end, $date)) {
                continue;
            }
            $key = 'S67:' . $sourcedefid . ':' . sha1(analyser::line_key($calendar, '') . '|'
                . analyser::line_key($data, (string) $member->rawname)) . ':' . (int) $member->agentid;
            $flags = $session->outofperiod ? [self::FLAG_OUTOFPERIOD] : [];
            $result[] = [self::MEETINGS, $key, $this->meeting(
                (string) ($calendar['instance'] ?? ''),
                $date,
                (string) ($calendar['place'] ?? ''),
                (string) ($calendar['duration'] ?? ''),
                $this->settings->text('presence_convoques'),
                $this->meeting_status(
                    trim((string) ($data['meetingstatus'] ?? '')),
                    (string) ($calendar['instance'] ?? ''),
                    $date,
                    $agent
                ),
                $campus
            ), $flags, []];
        }
        return $result;
    }

    /**
     * Clé de rapprochement d'une instance ou d'un module : casse, accents et espaces ignorés.
     *
     * @param string $text Texte.
     * @return string
     */
    public static function normalise(string $text): string {
        return name_matcher::normalise($text);
    }

    /**
     * Un cours : rubrique des cours ou de la formation continue selon son contexte et son cursus.
     *
     * @param array $fields Champs lus.
     * @param array $flags Signalements.
     * @param array $info Informations affichées, hors champs de la rubrique.
     * @return array [rubric, data, flags, info].
     */
    private function course(array $fields, array $flags, array $info): array {
        $fc = $this->settings->list('contextes_fc');
        $context = $fields['contexte'] ?? '';
        $attached = ($fields['cursus'] ?? '') !== '' ? $this->settings->table_value('cursus_contexte', $fields['cursus']) : '';
        if (($context !== '' && in_array($context, $fc, true)) || ($attached !== '' && in_array($attached, $fc, true))) {
            $fields['contexte'] = $context !== '' && in_array($context, $fc, true) ? $context : $attached;
            $fields['formation'] = $fields['cursus'] ?? '';
            return [self::CONTINUING, $this->continuing($fields), $flags, $info];
        }
        if ($context === '') {
            $fields['contexte'] = $this->settings->text('contexte_defaut');
        }
        $multiple = in_array(self::FLAG_MULTIPLE, $flags, true);
        $fields['realise'] = $this->settings->text($multiple ? 'realise_a_confirmer' : 'realise_defaut');
        return [self::TEACHING, $fields, $flags, $info];
    }

    /**
     * Une formation suivie, attestée : réalisée.
     *
     * @param string $training Type de formation.
     * @param string $date Date.
     * @param string $hours Heures.
     * @param string $title Intitulé précis, repris en commentaire.
     * @return array
     */
    private function training(string $training, string $date, string $hours, string $title): array {
        $rubric = $this->settings->text('rubrique_formations') ?: 'formations';
        $fields = [($this->settings->text('champ_formation') ?: 'formation') => $training, 'date' => $date, 'heures' => $hours];
        $donefield = $this->settings->text('champ_formation_realisee');
        if ($donefield !== '') {
            $fields[$donefield] = $this->settings->text('realise_defaut');
        }
        if ($title !== '' && $this->settings->field($rubric, 'commentaire')) {
            $fields['commentaire'] = $title;
        }
        return $fields;
    }

    /**
     * Champs d'un cours de formation continue : réalisé par défaut.
     *
     * @param array $fields Champs lus.
     * @return array
     */
    private function continuing(array $fields): array {
        return $fields + ['realise' => $this->settings->text('realise_defaut')];
    }

    /**
     * Une réunion : présence à confirmer sauf présence attestée, déplacement si le campus diffère du lieu.
     *
     * @param string $instance Instance.
     * @param string $date Date.
     * @param string $place Lieu.
     * @param string $duration Durée en heures.
     * @param string $presence Présence lue dans la source.
     * @param string $status Statut en réunion.
     * @param string $campus Campus de l'agent.
     * @return array
     */
    private function meeting(
        string $instance,
        string $date,
        string $place,
        string $duration,
        string $presence,
        string $status,
        string $campus
    ): array {
        $campuses = $this->settings->list('campus');
        $travel = '';
        if (
            $place !== '' && $campus !== '' && in_array($place, $campuses, true) && in_array($campus, $campuses, true)
                && $place !== $campus
        ) {
            $hours = $this->settings->number('deplacement_reunion');
            $travel = $hours === null ? '' : (string) $hours;
        }
        return ['instance' => $instance, 'date' => $date, 'lieu' => $place, 'heures' => $duration,
            'statut_reunion' => $status, 'heures_deplacement' => $travel,
            'presence' => $presence !== '' ? $presence : $this->settings->text('presence_convoques')];
    }

    /**
     * Valeur oui/non d'une case lue dans une source, dans la liste du paramétrage.
     *
     * @param string $bool « 1 », « 0 », ou vide si la case est absente.
     * @return string
     */
    private function yes_no(string $bool): string {
        if ($bool === '') {
            return '';
        }
        return (string) ($this->settings->list('oui_non')[$bool === '1' ? 0 : 1] ?? '');
    }
}
