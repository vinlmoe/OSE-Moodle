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

namespace mod_ose;

use mod_ose\local\campaign_manager;
use mod_ose\local\notification\mailer;
use mod_ose\local\source\batch_manager;

/**
 * Tests des courriels de la collecte : ouverture, rappels sans doublon, rejet, acceptation,
 * textes personnalisés.
 *
 * @package   mod_ose
 * @category  test
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_ose\local\notification\mailer
 * @covers    \mod_ose\task\send_notifications
 */
final class notification_test extends \advanced_testcase {
    /** @var \stdClass Instance du module. */
    private $ose;

    /** @var \mod_ose_generator Générateur du module. */
    private $generator;

    /** @var \stdClass Campagne en préparation. */
    private $campaign;

    /** @var \stdClass Déposant désigné. */
    private $head;

    /** @var \stdClass Second responsable du département. */
    private $second;

    /** @var \stdClass Source confiée au département. */
    private $sourcedef;

    /** @var \phpunit_message_sink Messages interceptés. */
    private $sink;

    /**
     * Prépare une campagne, un département à deux responsables et deux sources.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->sink = $this->redirectMessages();
        $course = $this->getDataGenerator()->create_course();
        $this->ose = $this->getDataGenerator()->create_module('ose', ['course' => $course]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_ose');
        $this->head = $this->getDataGenerator()->create_and_enrol($course, 'student', ['firstname' => 'Camille']);
        $this->second = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->campaign = $this->generator->create_campaign($this->ose, ['label' => 'Campagne test']);
        $this->generator->create_config($this->campaign, $this->generator->config_fixture('config_sources'));
        $dept = $this->generator->create_dept($this->campaign, ['name' => 'Alpha']);
        $this->generator->create_dept_head($dept, $this->head->id);
        $this->generator->create_dept_head($dept, $this->second->id);
        $this->sourcedef = $this->generator->create_source_def($this->campaign, ['sourcetype' => 'S10', 'title' => 'Missions',
            'deptid' => $dept->id, 'duedate' => time() + 10 * DAYSECS]);
        $this->generator->create_source_def($this->campaign, ['sourcetype' => 'S12', 'title' => 'Groupes',
            'depositorid' => $this->head->id]);
    }

    /**
     * Messages reçus par un utilisateur depuis le dernier relevé.
     *
     * @param \stdClass $user Destinataire.
     * @return \stdClass[]
     */
    private function received(\stdClass $user): array {
        $messages = array_values(array_filter($this->sink->get_messages(), static function (\stdClass $message) use ($user): bool {
            return $message->useridto == $user->id && $message->component === 'mod_ose';
        }));
        $this->sink->clear();
        return $messages;
    }

    /**
     * À l'ouverture de la collecte, chaque déposant reçoit un seul courriel qui liste ses sources ;
     * rouvrir la collecte ne le renvoie pas.
     */
    public function test_opening(): void {
        global $DB;

        $this->campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_COLLECTE);
        $this->assertSame(2, $DB->count_records('ose_notification', ['type' => mailer::TYPE_OPENING,
            'status' => mailer::STATUS_SENT]));
        $all = $this->sink->get_messages();
        $messages = $this->received($this->head);
        $this->assertCount(1, $messages);
        $this->assertSame('depositnotice', $messages[0]->eventtype);
        $this->assertStringContainsString('Campagne test', $messages[0]->subject);
        $this->assertStringContainsString('Camille', $messages[0]->fullmessage);
        $this->assertStringContainsString('- Missions', $messages[0]->fullmessage);
        $this->assertStringContainsString('- Groupes', $messages[0]->fullmessage);
        $this->assertStringContainsString('/mod/ose/deposits.php', $messages[0]->fullmessage);
        $second = array_values(array_filter($all, function (\stdClass $message): bool {
            return $message->useridto == $this->second->id;
        }));
        $this->assertCount(1, $second);
        $this->assertStringNotContainsString('- Groupes', $second[0]->fullmessage);

        // Retour en préparation puis nouvelle ouverture : personne n'est prévenu deux fois.
        campaign_manager::transition(
            $this->campaign->id,
            campaign_manager::STATE_COLLECTE,
            campaign_manager::STATE_PREPARATION,
            'Erreur de calendrier'
        );
        campaign_manager::transition($this->campaign->id, campaign_manager::STATE_PREPARATION, campaign_manager::STATE_COLLECTE);
        $this->assertSame([], $this->received($this->head));
        $this->assertSame(2, $DB->count_records('ose_notification', ['type' => mailer::TYPE_OPENING]));
    }

    /**
     * Les rappels partent aux délais réglés, une seule fois par échéance, même après une panne,
     * et jamais pour une source déposée.
     */
    public function test_reminders_are_never_sent_twice(): void {
        global $DB;

        set_config('reminderdays', '7,1', 'mod_ose');
        $this->campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_COLLECTE);
        $this->sink->clear();
        $due = (int) $this->sourcedef->duedate;

        // Avant le premier délai : rien.
        $this->assertSame(0, mailer::queue_reminders($due - 8 * DAYSECS));
        // Sept jours avant : un rappel par responsable ; la tâche rejouée n'ajoute rien.
        $this->assertSame(2, mailer::queue_reminders($due - 7 * DAYSECS + 60));
        $this->assertSame(0, mailer::queue_reminders($due - 7 * DAYSECS + 120));
        $this->assertSame(0, mailer::queue_reminders($due - 3 * DAYSECS));
        $this->assertSame(2, mailer::send_pending());
        $this->assertSame(0, mailer::send_pending());
        $messages = $this->received($this->head);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Missions', $messages[0]->subject);

        // La veille : le second rappel, une fois.
        $this->assertSame(2, mailer::queue_reminders($due - DAYSECS + 60));
        $this->assertSame(0, mailer::queue_reminders($due - 3600));
        // L'échéance passée, plus de rappel automatique.
        $this->assertSame(0, mailer::queue_reminders($due + 60));
        $this->assertSame(4, $DB->count_records('ose_notification', ['type' => mailer::TYPE_REMINDER]));

        // La tâche planifiée expédie ce qui attend, et rien de plus à la seconde exécution.
        $task = new \mod_ose\task\send_notifications();
        ob_start();
        $task->execute();
        $task->execute();
        ob_end_clean();
        $this->assertCount(1, $this->received($this->head));
        $this->assertSame(0, $DB->count_records('ose_notification', ['status' => mailer::STATUS_PENDING]));
    }

    /**
     * Après une longue panne, un seul rappel part : le dernier dû. Une source déposée n'est pas
     * rappelée ; une source rejetée l'est.
     */
    public function test_reminders_after_outage_and_deposit(): void {
        set_config('reminderdays', '7,1', 'mod_ose');
        $this->campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_COLLECTE);
        $due = (int) $this->sourcedef->duedate;

        // Rien n'a tourné entre J-8 et J-1 : un seul rappel par responsable, pas deux.
        $this->assertSame(2, mailer::queue_reminders($due - 3600));
        $this->assertSame(0, mailer::queue_reminders($due - 1800));
    }

    /**
     * Une source déposée n'est plus rappelée ; rejetée, elle l'est de nouveau.
     */
    public function test_reminders_follow_the_deposit(): void {
        set_config('reminderdays', '7,1', 'mod_ose');
        $this->campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_COLLECTE);
        $due = (int) $this->sourcedef->duedate;
        $this->generator->create_agent($this->campaign, ['lastname' => 'Hébrard', 'firstname' => 'Élodie']);

        $this->setUser($this->head);
        $batch = $this->generator->create_batch($this->sourcedef, [['agent' => 'Hébrard Élodie', 'mission' => 'M', 'eqtd' => '3']]);
        $this->assertSame(0, mailer::queue_reminders($due - 6 * DAYSECS));

        $this->setAdminUser();
        $this->sink->clear();
        batch_manager::reject($batch->id, 'Il manque une mission.');
        $messages = $this->received($this->head);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Il manque une mission.', $messages[0]->fullmessage);
        $this->assertStringContainsString('/mod/ose/batch.php', $messages[0]->fullmessage);
        $this->assertSame([], $this->received($this->second));
        $this->assertSame(2, mailer::queue_reminders($due - 6 * DAYSECS));
    }

    /**
     * Acceptation : le déposant est prévenu, une fois.
     */
    public function test_acceptance_notice(): void {
        global $DB;

        $this->campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_COLLECTE);
        $this->generator->create_agent($this->campaign, ['lastname' => 'Hébrard', 'firstname' => 'Élodie']);
        $this->setUser($this->head);
        $batch = $this->generator->create_batch($this->sourcedef, [['agent' => 'Hébrard Élodie', 'mission' => 'M', 'eqtd' => '3']]);
        $this->setAdminUser();
        $this->sink->clear();

        batch_manager::accept($batch->id);
        $messages = $this->received($this->head);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Missions', $messages[0]->subject);
        $again = mailer::queue($this->campaign, mailer::TYPE_ACCEPTED, $this->sourcedef->id, $this->head->id, $batch->id);
        $this->assertFalse($again);
        $this->assertSame(1, $DB->count_records('ose_notification', ['type' => mailer::TYPE_ACCEPTED]));
    }

    /**
     * Relance à la main : les déposants des sources désignées, avec le texte du rappel.
     */
    public function test_manual_reminder(): void {
        global $DB;

        $this->campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_COLLECTE);
        $this->sink->clear();
        $this->assertSame(2, mailer::remind($this->campaign, [$this->sourcedef]));
        $messages = $this->received($this->second);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Missions', $messages[0]->subject);
        $this->assertTrue($DB->record_exists('ose_log', ['oseid' => $this->ose->id, 'action' => 'sources_reminded']));
    }

    /**
     * Un texte personnalisé remplace celui par défaut ; on peut y revenir.
     */
    public function test_custom_template(): void {
        $default = mailer::template($this->ose->id, mailer::TYPE_REMINDER);
        $this->assertFalse($default->custom);
        $this->assertSame(get_string('mail:reminder:subject', 'mod_ose'), $default->subject);

        $body = 'Bonjour {firstname}, {source} pour le {duedate}.';
        mailer::save_template($this->ose->id, mailer::TYPE_REMINDER, 'Rappel : {source}', $body);
        $custom = mailer::template($this->ose->id, mailer::TYPE_MANUAL);
        $this->assertTrue($custom->custom);

        $this->campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_COLLECTE);
        $this->sink->clear();
        mailer::remind($this->campaign, [$this->sourcedef]);
        $messages = $this->received($this->head);
        $this->assertSame('Rappel : Missions', $messages[0]->subject);
        $this->assertStringStartsWith('Bonjour Camille, Missions pour le ', $messages[0]->fullmessage);
        $this->assertStringNotContainsString('{', $messages[0]->fullmessage);

        mailer::reset_template($this->ose->id, mailer::TYPE_REMINDER);
        $this->assertFalse(mailer::template($this->ose->id, mailer::TYPE_REMINDER)->custom);
        $this->expectException(\coding_exception::class);
        mailer::save_template($this->ose->id, 'inconnu', 'x', 'y');
    }

    /**
     * Un destinataire supprimé ne bloque pas la file : son envoi est abandonné.
     */
    public function test_deleted_recipient_is_skipped(): void {
        global $DB;

        $this->campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_COLLECTE);
        $this->assertTrue(mailer::queue($this->campaign, mailer::TYPE_MANUAL, $this->sourcedef->id, $this->second->id, 42));
        delete_user($this->second);
        $this->sink->clear();
        $this->assertSame(0, mailer::send_pending());
        $this->assertSame(mailer::STATUS_SKIPPED, $DB->get_field('ose_notification', 'status', ['refkey' => 42]));
    }

    /**
     * Un envoi qui échoue par une exception compte une tentative, n'arrête pas les suivants, et
     * finit abandonné au plafond de tentatives au lieu de bloquer la file à chaque passage.
     */
    public function test_failing_send_does_not_block_queue(): void {
        global $CFG, $DB;
        require_once(__DIR__ . '/fixtures/failing_string_manager.php');

        $this->campaign = $this->generator->transition($this->campaign, campaign_manager::STATE_COLLECTE);
        $DB->set_field('user', 'lang', \mod_ose_failing_string_manager::FAILING_LANG, ['id' => $this->head->id]);
        $this->assertTrue(mailer::queue($this->campaign, mailer::TYPE_MANUAL, $this->sourcedef->id, $this->head->id, 41));
        $this->assertTrue(mailer::queue($this->campaign, mailer::TYPE_MANUAL, $this->sourcedef->id, $this->second->id, 42));
        $this->sink->clear();
        $CFG->config_php_settings['customstringmanager'] = \mod_ose_failing_string_manager::class;
        get_string_manager(true);
        try {
            $this->assertSame(1, mailer::send_pending());
            $this->assertDebuggingCalled();
            $failed = $DB->get_record('ose_notification', ['refkey' => 41]);
            $this->assertSame(mailer::STATUS_PENDING, $failed->status);
            $this->assertSame(1, (int) $failed->attempts);
            $this->assertSame(mailer::STATUS_SENT, $DB->get_field('ose_notification', 'status', ['refkey' => 42]));
            for ($i = 1; $i < mailer::MAX_ATTEMPTS; $i++) {
                $this->assertSame(0, mailer::send_pending());
                $this->assertDebuggingCalled();
            }
            $this->assertSame(mailer::STATUS_SKIPPED, $DB->get_field('ose_notification', 'status', ['refkey' => 41]));
            $this->assertSame(0, mailer::send_pending());
        } finally {
            unset($CFG->config_php_settings['customstringmanager']);
            get_string_manager(true);
        }
    }
}
