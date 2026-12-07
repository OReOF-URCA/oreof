<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201183000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la portée (visibilite, composante_id, code) sur export_v2_modele et initialise les modèles par défaut en base';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE export_v2_modele ADD composante_id INT DEFAULT NULL, ADD code VARCHAR(64) DEFAULT NULL, ADD visibilite VARCHAR(24) DEFAULT \'personnel\' NOT NULL');
        $this->addSql('UPDATE export_v2_modele SET visibilite = CASE WHEN partage = 1 THEN \'etablissement\' ELSE \'personnel\' END');
        $this->addSql('DROP INDEX IDX_EXPORT_V2_MODELE_PARTAGE ON export_v2_modele');
        $this->addSql('ALTER TABLE export_v2_modele DROP partage');
        $this->addSql('CREATE INDEX IDX_EXPORT_V2_MODELE_VISIBILITE ON export_v2_modele (visibilite)');
        $this->addSql('CREATE INDEX IDX_EXPORT_V2_MODELE_COMPOSANTE ON export_v2_modele (composante_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_EXPORT_V2_MODELE_CODE ON export_v2_modele (code)');
        $this->addSql('ALTER TABLE export_v2_modele ADD CONSTRAINT FK_EXPORT_V2_MODELE_COMPOSANTE FOREIGN KEY (composante_id) REFERENCES composante (id) ON DELETE CASCADE');

        foreach ($this->defaultSeedRows() as $row) {
            $this->addSql(
                'INSERT INTO export_v2_modele (code, libelle, description, column_keys, default_alternance_only, visibilite, composante_id, auteur_id, created_at, updated_at) '
                . 'SELECT :code, :libelle, :description, :columnKeys, :alternance, :visibilite, NULL, NULL, NOW(), NOW() '
                . 'WHERE NOT EXISTS (SELECT 1 FROM export_v2_modele WHERE code = :codeCheck)',
                [
                    'code' => $row['code'],
                    'codeCheck' => $row['code'],
                    'libelle' => $row['libelle'],
                    'description' => $row['description'],
                    'columnKeys' => json_encode($row['columnKeys'], JSON_THROW_ON_ERROR),
                    'alternance' => $row['defaultAlternanceOnly'] ? 1 : 0,
                    'visibilite' => $row['visibilite'],
                ],
            );
        }
    }

    /**
     * @return list<array{code: string, libelle: string, description: string, visibilite: string, defaultAlternanceOnly: bool, columnKeys: list<string>}>
     */
    private function defaultSeedRows(): array
    {
        $statutDpe = ['dpe_ouverture', 'dpe_validation', 'dpe_remplissage', 'dpe_date_conseil', 'dpe_date_cfvu', 'formation_pv_conseil'];
        $responsables = [
            'resp_mention_nom', 'resp_mention_email', 'resp_mention_login',
            'co_resp_mention_nom', 'co_resp_mention_email', 'co_resp_mention_login',
            'resp_parcours_nom', 'resp_parcours_email', 'resp_parcours_login',
            'co_resp_parcours_nom', 'co_resp_parcours_email', 'co_resp_parcours_login',
        ];
        $identifiants = ['id_formation', 'formation_sigle', 'id_parcours', 'parcours_sigle', 'parcours_code_apogee', 'dpe_version'];
        $regimes = ['formation_rncp', 'parcours_alternance', 'regime_FI', 'regime_FI_APPRENTISSAGE', 'regime_FC', 'regime_FC_CONTRAT_PRO'];
        $seip = [
            'parcours_modalites_enseignement',
            'parcours_stage', 'parcours_stage_heures', 'parcours_stage_texte',
            'parcours_projet', 'parcours_projet_heures', 'parcours_projet_texte',
            'parcours_memoire', 'parcours_memoire_texte',
            'parcours_situation_pro', 'parcours_situation_pro_heures', 'parcours_situation_pro_texte',
        ];
        $semestres = ['semestre_1', 'semestre_2', 'semestre_3', 'semestre_4', 'semestre_5', 'semestre_6'];
        $volumes = ['vh_parcours_n1', 'vh_etu_n1', 'vh_etu_n', 'vh_ecart_etu', 'vh_eqtd_n1', 'vh_eqtd_n', 'vh_ecart_eqtd', 'vh_commentaire'];
        $carif = [
            'formation_niveau_entree', 'formation_niveau_sortie',
            'parcours_objectifs', 'parcours_contenu', 'parcours_prerequis',
            'parcours_poursuites', 'parcours_debouches', 'parcours_modalites_alternance', 'parcours_rythme',
        ];
        $allExtra = [
            'formation_in_rncp', 'formation_localisations', 'formation_composantes_inscription',
            'formation_etat_reconduction', 'parcours_codes_rome',
        ];

        return [
            [
                'code' => 'synthese',
                'libelle' => 'Synthèse offre de formation',
                'description' => 'Vue d\'ensemble des parcours avec statut DPE, validations, responsables et identifiants.',
                'visibilite' => 'etablissement',
                'defaultAlternanceOnly' => false,
                'columnKeys' => array_values(array_unique(array_merge($statutDpe, $responsables, $identifiants))),
            ],
            [
                'code' => 'regime',
                'libelle' => 'Régimes & RNCP',
                'description' => 'Codes RNCP, alternance et matrice dynamique des régimes d\'inscription.',
                'visibilite' => 'etablissement',
                'defaultAlternanceOnly' => false,
                'columnKeys' => array_values(array_unique(array_merge($statutDpe, $responsables, $regimes, $identifiants))),
            ],
            [
                'code' => 'responsables',
                'libelle' => 'Responsables & contacts',
                'description' => 'Annuaire des responsables et co-responsables de mentions et de parcours.',
                'visibilite' => 'etablissement',
                'defaultAlternanceOnly' => false,
                'columnKeys' => array_values(array_unique(array_merge($responsables, $identifiants))),
            ],
            [
                'code' => 'semestres_ouverts',
                'libelle' => 'Semestres ouverts / fermés',
                'description' => 'État d\'ouverture des semestres S1 à S6 par parcours et validation DPE.',
                'visibilite' => 'etablissement',
                'defaultAlternanceOnly' => false,
                'columnKeys' => array_values(array_unique(array_merge($statutDpe, $responsables, $semestres, $identifiants))),
            ],
            [
                'code' => 'volume_horaire',
                'libelle' => 'Volumes horaires (N / N-1)',
                'description' => 'Comparaison des heures étudiant et EqTD majorées entre la campagne courante et N-1.',
                'visibilite' => 'etablissement',
                'defaultAlternanceOnly' => false,
                'columnKeys' => array_values(array_unique(array_merge($volumes, $identifiants))),
            ],
            [
                'code' => 'cfvu',
                'libelle' => 'Tableau CFVU',
                'description' => 'Suivi de validation conseil / CFVU, présence du PV, remplissage et responsables.',
                'visibilite' => 'admin_ses',
                'defaultAlternanceOnly' => false,
                'columnKeys' => array_values(array_unique(array_merge($statutDpe, $responsables, $identifiants))),
            ],
            [
                'code' => 'seip',
                'libelle' => 'Tableau SEIP',
                'description' => 'Modalités d\'enseignement, stages, projets tutorés, TER/mémoires et situations professionnelles.',
                'visibilite' => 'admin_ses',
                'defaultAlternanceOnly' => false,
                'columnKeys' => array_values(array_unique(array_merge($seip, $identifiants))),
            ],
            [
                'code' => 'carif',
                'libelle' => 'CARIF / Alternance',
                'description' => 'Extraction dédiée aux parcours en alternance : textes descriptifs, RNCP, rythme et contacts.',
                'visibilite' => 'admin_ses',
                'defaultAlternanceOnly' => true,
                'columnKeys' => array_values(array_unique(array_merge($regimes, $carif, $responsables, $identifiants))),
            ],
            [
                'code' => 'complet',
                'libelle' => 'Extraction complète (parcours)',
                'description' => 'Toutes les colonnes disponibles sur l\'offre de formation au niveau parcours.',
                'visibilite' => 'admin_ses',
                'defaultAlternanceOnly' => false,
                'columnKeys' => array_values(array_unique(array_merge($statutDpe, $responsables, $regimes, $seip, $semestres, $volumes, $carif, $allExtra, $identifiants))),
            ],
        ];
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE export_v2_modele ADD partage TINYINT NOT NULL DEFAULT 0');
        $this->addSql('UPDATE export_v2_modele SET partage = CASE WHEN visibilite = \'personnel\' THEN 0 ELSE 1 END');
        $this->addSql('ALTER TABLE export_v2_modele DROP FOREIGN KEY FK_EXPORT_V2_MODELE_COMPOSANTE');
        $this->addSql('DROP INDEX UNIQ_EXPORT_V2_MODELE_CODE ON export_v2_modele');
        $this->addSql('DROP INDEX IDX_EXPORT_V2_MODELE_COMPOSANTE ON export_v2_modele');
        $this->addSql('DROP INDEX IDX_EXPORT_V2_MODELE_VISIBILITE ON export_v2_modele');
        $this->addSql('ALTER TABLE export_v2_modele DROP composante_id, DROP code, DROP visibilite');
        $this->addSql('CREATE INDEX IDX_EXPORT_V2_MODELE_PARTAGE ON export_v2_modele (partage)');
    }
}
