<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Nettoie notification_liste, normalise rf -> changeRf, migre les destinataires de publication et amorce les destinataires institutionnels configurables';
    }

    public function up(Schema $schema): void
    {
        // 1. Suppression des lignes orphelines / vides de notification_liste
        $this->addSql("DELETE FROM notification_liste WHERE profil_id IS NULL OR workflow = '' OR step = ''");

        // 2. Normalisation rf -> changeRf dans notification_liste (sans créer de doublon)
        $this->addSql(<<<'SQL'
            DELETE nl_rf
            FROM notification_liste nl_rf
            INNER JOIN notification_liste nl_cr
                ON nl_cr.profil_id = nl_rf.profil_id
               AND nl_cr.step = nl_rf.step
               AND nl_cr.workflow = 'changeRf'
            WHERE nl_rf.workflow = 'rf'
        SQL
        );
        $this->addSql("UPDATE notification_liste SET workflow = 'changeRf' WHERE workflow = 'rf'");

        // 3. Normalisation rf_* -> changeRf_* dans email_template
        $this->addSql(<<<'SQL'
            UPDATE email_template e
            LEFT JOIN email_template existing
                ON existing.workflow = CONCAT('changeRf_', SUBSTRING(e.workflow, 4))
            SET e.workflow = CONCAT('changeRf_', SUBSTRING(e.workflow, 4))
            WHERE LEFT(e.workflow, 3) = 'rf_'
              AND existing.id IS NULL
        SQL
        );

        // 4. Amorçage des destinataires directs / copies auparavant codés en dur
        $roleConfigs = [
            ['changeRf', 'valider_conseil', '["EMAIL_OREOF","EMAIL_CENTRAL"]', '[]'],
            ['changeRf', 'deposer_pv', '["EMAIL_OREOF","EMAIL_CENTRAL"]', '[]'],
            ['fiche', 'reserver_fiche_ses', '[]', '["EMAIL_OREOF"]'],
        ];

        foreach ($roleConfigs as [$wf, $place, $dest, $copies]) {
            $this->addSql(
                "INSERT INTO workflow_role_notification_config (workflow_name, place_name, destinataires, copies)
                 SELECT ?, ?, ?, ?
                 FROM (SELECT 1) AS _seed
                 WHERE NOT EXISTS (
                     SELECT 1 FROM workflow_role_notification_config
                     WHERE workflow_name = ? AND place_name = ?
                 )",
                [$wf, $place, $dest, $copies, $wf, $place]
            );
        }

        // 5. Amorçage des profils auparavant codés en dur dans les subscribers
        $profilSeeds = [
            ['changeRf', 'valider_ses', ['ROLE_DPE']],
            ['changeRf', 'reserver_ses', ['ROLE_DPE']],
            ['changeRf', 'reserver_cfvu', ['ROLE_DPE']],
            ['changeRf', 'valider_cfvu_avec_pv', ['ROLE_DPE', 'ROLE_RESP_FORMATION']],
            ['changeRf', 'valider_cfvu_attente_pv', ['ROLE_DPE', 'ROLE_RESP_FORMATION']],
            ['fiche', 'reserver_fiche_ses', ['ROLE_CO_RESP_FORMATION', 'ROLE_RESP_FORMATION', 'ROLE_RESP_PARCOURS', 'ROLE_CO_RESP_PARCOURS']],
            ['dpeParcoursPublication', 'programmer_publication_offre', ['ROLE_SES', 'ROLE_DPE', 'ROLE_RESP_FORMATION', 'ROLE_CO_RESP_FORMATION', 'ROLE_RESP_PARCOURS', 'ROLE_CO_RESP_PARCOURS']],
            ['dpeParcoursPublication', 'publier_offre', ['ROLE_SES', 'ROLE_DPE', 'ROLE_RESP_FORMATION', 'ROLE_CO_RESP_FORMATION', 'ROLE_RESP_PARCOURS', 'ROLE_CO_RESP_PARCOURS']],
            ['dpeParcoursPublication', 'annuler_publication_offre', ['ROLE_SES', 'ROLE_DPE', 'ROLE_RESP_FORMATION', 'ROLE_CO_RESP_FORMATION', 'ROLE_RESP_PARCOURS', 'ROLE_CO_RESP_PARCOURS']],
            ['dpeParcoursPublication', 'programmer_republication_offre', ['ROLE_SES', 'ROLE_DPE', 'ROLE_RESP_FORMATION', 'ROLE_CO_RESP_FORMATION', 'ROLE_RESP_PARCOURS', 'ROLE_CO_RESP_PARCOURS']],
            ['dpeParcoursPublication', 'republier_offre', ['ROLE_SES', 'ROLE_DPE', 'ROLE_RESP_FORMATION', 'ROLE_CO_RESP_FORMATION', 'ROLE_RESP_PARCOURS', 'ROLE_CO_RESP_PARCOURS']],
            ['dpeParcoursPublication', 'annuler_republication_offre', ['ROLE_SES', 'ROLE_DPE', 'ROLE_RESP_FORMATION', 'ROLE_CO_RESP_FORMATION', 'ROLE_RESP_PARCOURS', 'ROLE_CO_RESP_PARCOURS']],
            ['dpeParcoursPublication', 'programmer_publication_maquettes', ['ROLE_SES', 'ROLE_DPE', 'ROLE_RESP_FORMATION', 'ROLE_CO_RESP_FORMATION', 'ROLE_RESP_PARCOURS', 'ROLE_CO_RESP_PARCOURS']],
            ['dpeParcoursPublication', 'publier_maquettes', ['ROLE_SES', 'ROLE_DPE', 'ROLE_RESP_FORMATION', 'ROLE_CO_RESP_FORMATION', 'ROLE_RESP_PARCOURS', 'ROLE_CO_RESP_PARCOURS']],
            ['dpeParcoursPublication', 'annuler_publication_maquettes', ['ROLE_SES', 'ROLE_DPE', 'ROLE_RESP_FORMATION', 'ROLE_CO_RESP_FORMATION', 'ROLE_RESP_PARCOURS', 'ROLE_CO_RESP_PARCOURS']],
            ['dpeParcoursPublication', 'annuler_publication_maquettes_non_publie', ['ROLE_SES', 'ROLE_DPE', 'ROLE_RESP_FORMATION', 'ROLE_CO_RESP_FORMATION', 'ROLE_RESP_PARCOURS', 'ROLE_CO_RESP_PARCOURS']],
            ['dpeParcoursPublication', 'depublier', ['ROLE_SES', 'ROLE_DPE', 'ROLE_RESP_FORMATION', 'ROLE_CO_RESP_FORMATION', 'ROLE_RESP_PARCOURS', 'ROLE_CO_RESP_PARCOURS']],
        ];

        foreach ($profilSeeds as [$wf, $step, $codes]) {
            $placeholders = implode(', ', array_fill(0, count($codes), '?'));
            $params = array_merge([$wf, $step], $codes, [$wf, $step]);

            $this->addSql(
                "INSERT INTO notification_liste (profil_id, workflow, step)
                 SELECT p.id, ?, ?
                 FROM profil p
                 WHERE p.code IN ($placeholders)
                   AND NOT EXISTS (
                       SELECT 1 FROM notification_liste nl
                       WHERE nl.profil_id = p.id AND nl.workflow = ? AND nl.step = ?
                   )",
                $params
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM workflow_role_notification_config WHERE (workflow_name = 'changeRf' AND place_name IN ('valider_conseil', 'deposer_pv')) OR (workflow_name = 'fiche' AND place_name = 'reserver_fiche_ses')");
        $this->addSql("DELETE FROM notification_liste WHERE workflow = 'dpeParcoursPublication'");
    }
}
