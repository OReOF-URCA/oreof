<?php

declare(strict_types=1);

namespace App\Service\ExportV2;

use App\Entity\DpeParcours;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Enums\EtatDpeEnum;
use App\Referentiel\ReferentielManager;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2ColumnDefinition;
use App\Service\ExportV2\Dto\ExportV2Context;
use App\Service\ExportV2\Dto\ExportV2EntityGroup;
use App\Service\VolumeHoraireParcoursCalculator;

final readonly class ExportV2ColumnCatalog
{
    public function __construct(
        private ExportV2BaseRowBuilder          $baseRowBuilder,
        private ReferentielManager              $referentielManager,
        private VolumeHoraireParcoursCalculator $volumeHoraireParcoursCalculator,
    )
    {
    }

    /**
     * @return list<string>
     */
    public function getAllColumnKeys(): array
    {
        return array_keys($this->getDefinitionsByKey());
    }

    /**
     * @return array<string, ExportV2ColumnDefinition>
     */
    public function getDefinitionsByKey(?ExportV2Context $context = null): array
    {
        $map = [];
        foreach ($this->getEntityGroups($context) as $group) {
            foreach ($group->columns as $column) {
                $map[$column->key] = $column;
            }
        }

        return $map;
    }

    /**
     * @return list<ExportV2EntityGroup>
     */
    public function getEntityGroups(?ExportV2Context $context = null): array
    {
        $regimesLabels = ($context !== null && $context->regimesLabels !== [])
            ? $context->regimesLabels
            : $this->referentielManager->choices('regime_inscription');

        $prevLabel = $context?->getCampagnePrecedenteLabel() ?? 'N-1';
        $currLabel = $context?->getCampagneCouranteLabel() ?? 'N';

        $regimeColumns = [];
        foreach ($regimesLabels as $key => $label) {
            $regimeColumns[] = new ExportV2ColumnDefinition(
                key: 'regime_' . $key,
                label: $label,
                entityKey: 'regimes',
                entityLabel: 'Régimes d\'inscription',
                fieldRef: 'Annee / Parcours::regimeInscription[' . $key . ']',
                description: 'Indique par "X" si le parcours est ouvert au régime "' . $label . '".',
                align: 'center',
                requires: ['regimes'],
            );
        }

        $semestreColumns = [];
        for ($i = 1; $i <= 6; $i++) {
            $semestreColumns[] = new ExportV2ColumnDefinition(
                key: 'semestre_' . $i,
                label: 'Semestre ' . $i,
                entityKey: 'semestres',
                entityLabel: 'Entité SemestreParcours',
                fieldRef: 'SemestreParcours[' . $i . ']::ouvert',
                description: 'Statut Ouvert / Fermé du semestre ' . $i . '.',
                align: 'center',
            );
        }

        return [
            new ExportV2EntityGroup(
                key: 'formation',
                label: 'Entité Formation',
                entityName: 'Formation',
                description: 'Champs portés au niveau de la mention / formation.',
                columns: [
                    new ExportV2ColumnDefinition(
                        key: 'formation_sigle',
                        label: 'Sigle Formation',
                        entityKey: 'formation',
                        entityLabel: 'Entité Formation',
                        fieldRef: 'Formation::sigle',
                        description: 'Sigle court de la formation.',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'formation_rncp',
                        label: 'RNCP',
                        entityKey: 'formation',
                        entityLabel: 'Entité Formation',
                        fieldRef: 'Parcours|Formation::codeRNCP',
                        description: 'Code RNCP (parcours ou repli sur la formation).',
                        align: 'center',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'formation_in_rncp',
                        label: 'Inscrite au RNCP',
                        entityKey: 'formation',
                        entityLabel: 'Entité Formation',
                        fieldRef: 'Formation::inRncp',
                        description: 'Indique si la formation relève d\'une fiche RNCP (Oui / Non).',
                        align: 'center',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'formation_niveau_entree',
                        label: 'Niveau entrée',
                        entityKey: 'formation',
                        entityLabel: 'Entité Formation',
                        fieldRef: 'Formation::niveauEntree',
                        description: 'Niveau de formation requis à l\'entrée.',
                        requires: ['niveaux'],
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'formation_niveau_sortie',
                        label: 'Niveau sortie',
                        entityKey: 'formation',
                        entityLabel: 'Entité Formation',
                        fieldRef: 'Formation::niveauSortie',
                        description: 'Niveau de formation validé à la sortie.',
                        requires: ['niveaux'],
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'formation_localisations',
                        label: 'Localisations mention',
                        entityKey: 'formation',
                        entityLabel: 'Entité Formation',
                        fieldRef: 'Formation::localisationMention',
                        description: 'Villes d\'implantation associées à la mention.',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'formation_composantes_inscription',
                        label: 'Composantes inscription',
                        entityKey: 'formation',
                        entityLabel: 'Entité Formation',
                        fieldRef: 'Formation::composantesInscription',
                        description: 'Liste des composantes d\'inscription rattachées à la formation.',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'formation_etat_reconduction',
                        label: 'Reconduction formation',
                        entityKey: 'formation',
                        entityLabel: 'Entité Formation',
                        fieldRef: 'Formation::etatReconduction',
                        description: 'État de reconduction DPE porté par la formation.',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'formation_pv_conseil',
                        label: 'Présence PV',
                        entityKey: 'formation',
                        entityLabel: 'Entité Formation',
                        fieldRef: 'HistoriqueFormation::documentPv',
                        description: 'Indique si un procès-verbal de conseil de composante est déposé.',
                        align: 'center',
                        requires: ['historique'],
                    ),
                ],
            ),
            new ExportV2EntityGroup(
                key: 'parcours',
                label: 'Entité Parcours',
                entityName: 'Parcours',
                description: 'Champs propres à chaque parcours (codes, modalités pédagogiques, textes descriptifs).',
                columns: [
                    new ExportV2ColumnDefinition(
                        key: 'parcours_sigle',
                        label: 'Sigle Parcours',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::sigle',
                        description: 'Sigle court du parcours.',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_code_apogee',
                        label: 'Code Apogée Parcours',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::codeApogee',
                        description: 'Code caractère Apogée du parcours.',
                        align: 'center',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_alternance',
                        label: 'Alternance',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::isAlternance()',
                        description: 'Indique si le parcours est ouvert à l\'apprentissage ou contrat pro (Oui / Non).',
                        align: 'center',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_modalites_enseignement',
                        label: 'Modalités enseignement',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::modalitesEnseignement',
                        description: 'Présentiel, distanciel ou hybride.',
                        requires: ['modalites'],
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_modalites_alternance',
                        label: 'Modalités d\'alternance',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::modalitesAlternance',
                        description: 'Texte décrivant l\'organisation de l\'alternance.',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_rythme',
                        label: 'Rythme de formation',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::rythmeFormation',
                        description: 'Rythme de formation (initial, aménagé, texte...).',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_codes_rome',
                        label: 'Codes ROME',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::codesRome',
                        description: 'Codes ROME normalisés associés au parcours.',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_stage',
                        label: 'Stage',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::hasStage',
                        description: 'Indique si un stage est prévu (Oui / Non).',
                        align: 'center',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_stage_heures',
                        label: 'Heures stage',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::nbHeuresStages',
                        description: 'Volume horaire de stage.',
                        align: 'right',
                        type: 'number',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_stage_texte',
                        label: 'Modalités stage',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::stageText',
                        description: 'Description détaillée des stages.',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_projet',
                        label: 'Projet',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::hasProjet',
                        description: 'Indique si un projet tutoré est prévu (Oui / Non).',
                        align: 'center',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_projet_heures',
                        label: 'Heures projet',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::nbHeuresProjet',
                        description: 'Volume horaire du projet tutoré.',
                        align: 'right',
                        type: 'number',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_projet_texte',
                        label: 'Modalités projet',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::projetText',
                        description: 'Description détaillée du projet tutoré.',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_memoire',
                        label: 'TER / Mémoire',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::hasMemoire',
                        description: 'Indique si un TER ou mémoire est prévu (Oui / Non).',
                        align: 'center',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_memoire_texte',
                        label: 'Modalités TER / Mémoire',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::memoireText',
                        description: 'Description détaillée du mémoire / TER.',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_situation_pro',
                        label: 'Situation pro.',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::hasSituationPro',
                        description: 'Mise en situation professionnelle (Oui / Non).',
                        align: 'center',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_situation_pro_heures',
                        label: 'Heures sit. pro.',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::nbHeuresSituationPro',
                        description: 'Volume horaire de mise en situation professionnelle.',
                        align: 'right',
                        type: 'number',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_situation_pro_texte',
                        label: 'Modalités sit. pro.',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::situationProText',
                        description: 'Description détaillée des situations professionnelles.',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_objectifs',
                        label: 'Objectifs',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::objectifsParcours',
                        description: 'Objectifs du parcours (ou de la formation en repli).',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_contenu',
                        label: 'Contenu de formation',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::contenuFormation',
                        description: 'Contenu de la formation (parcours ou mention).',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_resultats_attendus',
                        label: 'Résultats attendus',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::resultatsAttendus',
                        description: 'Compétences et résultats attendus.',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_prerequis',
                        label: 'Prérequis',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::prerequis',
                        description: 'Prérequis d\'accès au parcours.',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_poursuites',
                        label: 'Poursuites d\'études',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::poursuitesEtudes',
                        description: 'Poursuites d\'études possibles.',
                        wrap: true,
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'parcours_debouches',
                        label: 'Débouchés',
                        entityKey: 'parcours',
                        entityLabel: 'Entité Parcours',
                        fieldRef: 'Parcours::debouches',
                        description: 'Débouchés professionnels et secteurs visés.',
                        wrap: true,
                    ),
                ],
            ),
            new ExportV2EntityGroup(
                key: 'dpe',
                label: 'Entité DpeParcours (Campagne & Workflow)',
                entityName: 'DpeParcours',
                description: 'Suivi de campagne, validation workflow et taux de remplissage.',
                columns: [
                    new ExportV2ColumnDefinition(
                        key: 'dpe_ouverture',
                        label: 'État ouverture',
                        entityKey: 'dpe',
                        entityLabel: 'Entité DpeParcours',
                        fieldRef: 'DpeParcours::etatReconduction',
                        description: 'Ouverture / reconduction sur la campagne courante.',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'dpe_validation',
                        label: 'État validation',
                        entityKey: 'dpe',
                        entityLabel: 'Entité DpeParcours',
                        fieldRef: 'DpeParcours::etatValidation',
                        description: 'Étape courante du workflow DPE.',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'dpe_remplissage',
                        label: 'Remplissage (%)',
                        entityKey: 'dpe',
                        entityLabel: 'Entité DpeParcours',
                        fieldRef: 'Parcours::remplissage',
                        description: 'Pourcentage global de remplissage du parcours.',
                        align: 'right',
                        type: 'number',
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'dpe_date_conseil',
                        label: 'Validation composante',
                        entityKey: 'dpe',
                        entityLabel: 'Entité DpeParcours',
                        fieldRef: 'HistoriqueParcours[conseil]::date',
                        description: 'Date du dernier passage en conseil de composante.',
                        align: 'center',
                        requires: ['historique'],
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'dpe_date_cfvu',
                        label: 'Validation CFVU',
                        entityKey: 'dpe',
                        entityLabel: 'Entité DpeParcours',
                        fieldRef: 'HistoriqueParcours[cfvu]::date',
                        description: 'Date du dernier passage en CFVU.',
                        align: 'center',
                        requires: ['historique'],
                    ),
                    new ExportV2ColumnDefinition(
                        key: 'dpe_version',
                        label: 'Version DPE',
                        entityKey: 'dpe',
                        entityLabel: 'Entité DpeParcours',
                        fieldRef: 'DpeParcours::version',
                        description: 'Numéro de version DPE du parcours.',
                        align: 'center',
                    ),
                ],
            ),
            new ExportV2EntityGroup(
                key: 'responsables',
                label: 'Entité User (Responsables & Co-responsables)',
                entityName: 'User',
                description: 'Identité, email et login des responsables de mention et de parcours.',
                columns: [
                    new ExportV2ColumnDefinition('resp_mention_nom', 'Resp. mention', 'responsables', 'Entité User', 'Formation::responsableMention.display', 'Nom et prénom du responsable de mention.'),
                    new ExportV2ColumnDefinition('resp_mention_email', 'Resp. mention email', 'responsables', 'Entité User', 'Formation::responsableMention.email', 'Adresse email du responsable de mention.'),
                    new ExportV2ColumnDefinition('resp_mention_login', 'Resp. mention login', 'responsables', 'Entité User', 'Formation::responsableMention.username', 'Identifiant universitaire du responsable de mention.'),
                    new ExportV2ColumnDefinition('co_resp_mention_nom', 'Co-resp. mention', 'responsables', 'Entité User', 'Formation::coResponsable.display', 'Nom et prénom du co-responsable de mention.'),
                    new ExportV2ColumnDefinition('co_resp_mention_email', 'Co-resp. mention email', 'responsables', 'Entité User', 'Formation::coResponsable.email', 'Adresse email du co-responsable de mention.'),
                    new ExportV2ColumnDefinition('co_resp_mention_login', 'Co-resp. mention login', 'responsables', 'Entité User', 'Formation::coResponsable.username', 'Identifiant du co-responsable de mention.'),
                    new ExportV2ColumnDefinition('resp_parcours_nom', 'Resp. parcours', 'responsables', 'Entité User', 'Parcours::respParcours.display', 'Nom et prénom du responsable de parcours.'),
                    new ExportV2ColumnDefinition('resp_parcours_email', 'Resp. parcours email', 'responsables', 'Entité User', 'Parcours::respParcours.email', 'Adresse email du responsable de parcours.'),
                    new ExportV2ColumnDefinition('resp_parcours_login', 'Resp. parcours login', 'responsables', 'Entité User', 'Parcours::respParcours.username', 'Identifiant du responsable de parcours.'),
                    new ExportV2ColumnDefinition('co_resp_parcours_nom', 'Co-resp. parcours', 'responsables', 'Entité User', 'Parcours::coResponsable.display', 'Nom et prénom du co-responsable de parcours.'),
                    new ExportV2ColumnDefinition('co_resp_parcours_email', 'Co-resp. parcours email', 'responsables', 'Entité User', 'Parcours::coResponsable.email', 'Adresse email du co-responsable de parcours.'),
                    new ExportV2ColumnDefinition('co_resp_parcours_login', 'Co-resp. parcours login', 'responsables', 'Entité User', 'Parcours::coResponsable.username', 'Identifiant du co-responsable de parcours.'),
                ],
            ),
            new ExportV2EntityGroup(
                key: 'regimes',
                label: 'Régimes d\'inscription (Année / Parcours)',
                entityName: 'Annee / Parcours',
                description: 'Une colonne par régime d\'inscription actif dans le référentiel.',
                columns: $regimeColumns,
            ),
            new ExportV2EntityGroup(
                key: 'semestres',
                label: 'Entité SemestreParcours (S1 à S6)',
                entityName: 'SemestreParcours',
                description: 'État d\'ouverture de chaque semestre du parcours.',
                columns: $semestreColumns,
            ),
            new ExportV2EntityGroup(
                key: 'volumes',
                label: 'Entité VolumeHoraireParcours (N / N-1)',
                entityName: 'VolumeHoraireParcours',
                description: 'Heures étudiant et EqTD majorées comparées à la campagne précédente.',
                columns: [
                    new ExportV2ColumnDefinition('vh_parcours_n1', 'Parcours ' . $prevLabel, 'volumes', 'Entité VolumeHoraireParcours', 'Parcours::parcoursOrigineCopie', 'Parcours d\'origine N-1.', requires: ['volumes']),
                    new ExportV2ColumnDefinition('vh_etu_n1', 'Heures Etu. ' . $prevLabel, 'volumes', 'Entité VolumeHoraireParcours', 'VolumeHoraireParcours(N-1)::heuresTotal', 'Heures étudiant sur la campagne précédente.', align: 'right', type: 'number', requires: ['volumes']),
                    new ExportV2ColumnDefinition('vh_etu_n', 'Heures Etu. ' . $currLabel, 'volumes', 'Entité VolumeHoraireParcours', 'VolumeHoraireParcours(N)::heuresTotal', 'Heures étudiant sur la campagne courante.', align: 'right', type: 'number', requires: ['volumes']),
                    new ExportV2ColumnDefinition('vh_ecart_etu', 'Écart Etu.', 'volumes', 'Entité VolumeHoraireParcours', 'HeuresEtu(N) - HeuresEtu(N-1)', 'Écart en heures étudiant entre N et N-1.', align: 'right', type: 'number', requires: ['volumes']),
                    new ExportV2ColumnDefinition('vh_eqtd_n1', 'Heures EqTD maj. ' . $prevLabel, 'volumes', 'Entité VolumeHoraireParcours', 'VolumeHoraireParcours(N-1)::heuresTotalMajore', 'Heures EqTD majorées sur la campagne précédente.', align: 'right', type: 'number', requires: ['volumes']),
                    new ExportV2ColumnDefinition('vh_eqtd_n', 'Heures EqTD maj. ' . $currLabel, 'volumes', 'Entité VolumeHoraireParcours', 'VolumeHoraireParcours(N)::heuresTotalMajore', 'Heures EqTD majorées sur la campagne courante.', align: 'right', type: 'number', requires: ['volumes']),
                    new ExportV2ColumnDefinition('vh_ecart_eqtd', 'Écart EqTD maj.', 'volumes', 'Entité VolumeHoraireParcours', 'EqTDMaj(N) - EqTDMaj(N-1)', 'Écart en heures EqTD majorées entre N et N-1.', align: 'right', type: 'number', requires: ['volumes']),
                    new ExportV2ColumnDefinition('vh_commentaire', 'Commentaire volume', 'volumes', 'Entité VolumeHoraireParcours', 'Calcul volume horaire', 'Remarques de calcul ou parcours non ouvert.', wrap: true, requires: ['volumes']),
                ],
            ),
            new ExportV2EntityGroup(
                key: 'identifiants',
                label: 'Identifiants techniques',
                entityName: 'Base / IDs',
                description: 'Identifiants primaires en base pour croisements externes.',
                columns: [
                    new ExportV2ColumnDefinition('id_formation', 'ID Formation', 'identifiants', 'Identifiants', 'Formation::id', 'Identifiant technique de la formation.', align: 'right', type: 'number'),
                    new ExportV2ColumnDefinition('id_parcours', 'ID Parcours', 'identifiants', 'Identifiants', 'Parcours::id', 'Identifiant technique du parcours.', align: 'right', type: 'number'),
                    new ExportV2ColumnDefinition('id_dpe_parcours', 'ID DPE Parcours', 'identifiants', 'Identifiants', 'DpeParcours::id', 'Identifiant technique de la fiche DPE parcours.', align: 'right', type: 'number'),
                ],
            ),
        ];
    }

    /**
     * @param list<string> $blockCodes
     *
     * @return list<string>
     */
    public function getColumnKeysForLegacyBlocks(array $blockCodes): array
    {
        $mapping = [
            'statut_dpe' => ['dpe_ouverture', 'dpe_validation', 'dpe_remplissage', 'dpe_date_conseil', 'dpe_date_cfvu', 'formation_pv_conseil'],
            'responsables' => [
                'resp_mention_nom', 'resp_mention_email', 'resp_mention_login',
                'co_resp_mention_nom', 'co_resp_mention_email', 'co_resp_mention_login',
                'resp_parcours_nom', 'resp_parcours_email', 'resp_parcours_login',
                'co_resp_parcours_nom', 'co_resp_parcours_email', 'co_resp_parcours_login',
            ],
            'regimes_rncp' => $this->buildRegimeBlockKeys(),
            'seip' => [
                'parcours_modalites_enseignement',
                'parcours_stage', 'parcours_stage_heures', 'parcours_stage_texte',
                'parcours_projet', 'parcours_projet_heures', 'parcours_projet_texte',
                'parcours_memoire', 'parcours_memoire_texte',
                'parcours_situation_pro', 'parcours_situation_pro_heures', 'parcours_situation_pro_texte',
            ],
            'semestres_ouverts' => ['semestre_1', 'semestre_2', 'semestre_3', 'semestre_4', 'semestre_5', 'semestre_6'],
            'volumes_horaires' => ['vh_parcours_n1', 'vh_etu_n1', 'vh_etu_n', 'vh_ecart_etu', 'vh_eqtd_n1', 'vh_eqtd_n', 'vh_ecart_eqtd', 'vh_commentaire'],
            'textes_carif' => [
                'formation_niveau_entree', 'formation_niveau_sortie',
                'parcours_objectifs', 'parcours_contenu', 'parcours_prerequis',
                'parcours_poursuites', 'parcours_debouches', 'parcours_modalites_alternance', 'parcours_rythme',
            ],
            'identifiants' => ['id_formation', 'formation_sigle', 'id_parcours', 'parcours_sigle', 'parcours_code_apogee', 'dpe_version'],
        ];

        $keys = [];
        foreach ($blockCodes as $blockCode) {
            foreach ($mapping[$blockCode] ?? [] as $colKey) {
                $keys[] = $colKey;
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @return list<string>
     */
    private function buildRegimeBlockKeys(): array
    {
        $keys = ['formation_rncp', 'parcours_alternance'];
        foreach (array_keys($this->referentielManager->choices('regime_inscription')) as $key) {
            $keys[] = 'regime_' . $key;
        }

        return $keys;
    }

    /**
     * @param list<string> $columnKeys
     *
     * @return list<ExportV2Column>
     */
    public function resolveColumns(array $columnKeys, ExportV2Context $context): array
    {
        $definitions = $this->getDefinitionsByKey($context);
        $columns = [];
        foreach ($this->normalizeColumnKeys($columnKeys) as $key) {
            if (isset($definitions[$key])) {
                $columns[] = $definitions[$key]->toColumn();
            }
        }

        return $columns;
    }

    /**
     * @param list<string> $rawKeys
     *
     * @return list<string>
     */
    public function normalizeColumnKeys(array $rawKeys): array
    {
        $aliases = $this->getLegacyAliases();
        $validKeys = $this->getDefinitionsByKey();

        $resolved = [];
        foreach ($rawKeys as $rawKey) {
            $key = $aliases[$rawKey] ?? $rawKey;
            if (isset($validKeys[$key])) {
                $resolved[] = $key;
            }
        }

        return array_values(array_unique($resolved));
    }

    /**
     * @return array<string, string>
     */
    private function getLegacyAliases(): array
    {
        return [
            'dpe_pv' => 'formation_pv_conseil',
            'rncp_code' => 'formation_rncp',
            'regimes_alternance' => 'parcours_alternance',
            'seip_modalites' => 'parcours_modalites_enseignement',
            'seip_stage' => 'parcours_stage',
            'seip_stage_heures' => 'parcours_stage_heures',
            'seip_stage_texte' => 'parcours_stage_texte',
            'seip_projet' => 'parcours_projet',
            'seip_projet_heures' => 'parcours_projet_heures',
            'seip_projet_texte' => 'parcours_projet_texte',
            'seip_memoire' => 'parcours_memoire',
            'seip_memoire_texte' => 'parcours_memoire_texte',
            'seip_situation_pro' => 'parcours_situation_pro',
            'seip_situation_pro_heures' => 'parcours_situation_pro_heures',
            'seip_situation_pro_texte' => 'parcours_situation_pro_texte',
            'carif_niveau_entree' => 'formation_niveau_entree',
            'carif_niveau_sortie' => 'formation_niveau_sortie',
            'carif_objectifs' => 'parcours_objectifs',
            'carif_contenu' => 'parcours_contenu',
            'carif_prerequis' => 'parcours_prerequis',
            'carif_poursuites' => 'parcours_poursuites',
            'carif_debouches' => 'parcours_debouches',
            'carif_alternance' => 'parcours_modalites_alternance',
            'carif_rythme' => 'parcours_rythme',
            'sigle_formation' => 'formation_sigle',
            'sigle_parcours' => 'parcours_sigle',
            'code_apogee_parcours' => 'parcours_code_apogee',
            'version_dpe' => 'dpe_version',
        ];
    }

    /**
     * @param list<string> $columnKeys
     *
     * @return list<string|int|float>
     */
    public function extractValues(DpeParcours $dpeParcours, array $columnKeys, ExportV2Context $context): array
    {
        $normalizedKeys = $this->normalizeColumnKeys($columnKeys);
        if ($normalizedKeys === []) {
            return [];
        }

        $parcours = $dpeParcours->getParcours();
        $formation = $parcours?->getFormation();

        $volumeData = null;
        if ($this->getRequiredContextFlags($normalizedKeys)['volumes']) {
            $volumeData = $this->computeVolumeValues($dpeParcours, $parcours, $context);
        }

        $values = [];
        foreach ($normalizedKeys as $key) {
            $values[] = $this->extractSingleValue($key, $dpeParcours, $parcours, $formation, $context, $volumeData);
        }

        return $values;
    }

    /**
     * @param list<string> $columnKeys
     *
     * @return array{historique: bool, volumes: bool, regimes: bool, modalites: bool, niveaux: bool}
     */
    public function getRequiredContextFlags(array $columnKeys): array
    {
        $flags = [
            'historique' => false,
            'volumes' => false,
            'regimes' => false,
            'modalites' => false,
            'niveaux' => false,
        ];

        $definitions = $this->getDefinitionsByKey();
        foreach ($this->normalizeColumnKeys($columnKeys) as $key) {
            foreach ($definitions[$key]->requires ?? [] as $req) {
                if (array_key_exists($req, $flags)) {
                    $flags[$req] = true;
                }
            }
        }

        return $flags;
    }

    /**
     * @return array<string, string|int|float>
     */
    private function computeVolumeValues(DpeParcours $dpeParcours, ?Parcours $parcours, ExportV2Context $context): array
    {
        if (!$parcours instanceof Parcours) {
            return [
                'vh_parcours_n1' => '',
                'vh_etu_n1' => '',
                'vh_etu_n' => '',
                'vh_ecart_etu' => '',
                'vh_eqtd_n1' => '',
                'vh_eqtd_n' => '',
                'vh_ecart_eqtd' => '',
                'vh_commentaire' => '',
            ];
        }

        $origine = $parcours->getParcoursOrigineCopie();
        $parcoursN1Label = match (true) {
            $origine === null => 'Pas de parcours N-1',
            $origine->isParcoursDefaut() => 'Sans parcours',
            default => $origine->getDisplay(),
        };

        $previousRef = $origine ?? $parcours;
        $previousRefId = $previousRef->getId();
        $previousVolume = $previousRefId !== null ? ($context->volumesPrecedents[$previousRefId] ?? null) : null;

        $heuresPrecedentes = $previousVolume?->getHeuresTotal();
        $heuresPrecedentesMaj = $previousVolume?->getHeuresTotalMajore();

        $commentaire = $dpeParcours->isNonOuvert() ? 'Parcours non ouvert' : '';
        $heuresCourantes = '';
        $heuresCourantesMaj = '';
        $ecart = '';
        $ecartMaj = '';

        try {
            $parcoursId = $parcours->getId();
            $currentVolume = ($parcoursId !== null && isset($context->volumesCourants[$parcoursId]))
                ? $context->volumesCourants[$parcoursId]
                : $this->volumeHoraireParcoursCalculator->calculate($parcours, $context->campagneCollecte);

            $total = $currentVolume->getHeuresTotal();
            $totalMaj = $currentVolume->getHeuresTotalMajore();

            $heuresCourantes = $this->formatHeures($total);
            $heuresCourantesMaj = $this->formatHeures($totalMaj);

            if ($heuresPrecedentes !== null) {
                $ecart = $this->formatHeures($total - $heuresPrecedentes);
            }
            if ($heuresPrecedentesMaj !== null) {
                $ecartMaj = $this->formatHeures($totalMaj - $heuresPrecedentesMaj);
            }
        } catch (\Throwable $e) {
            $commentaire = trim($commentaire . ' Erreur calcul volume : ' . $e->getMessage());
        }

        return [
            'vh_parcours_n1' => $parcoursN1Label,
            'vh_etu_n1' => $heuresPrecedentes !== null ? $this->formatHeures($heuresPrecedentes) : '',
            'vh_etu_n' => $heuresCourantes,
            'vh_ecart_etu' => $ecart,
            'vh_eqtd_n1' => $heuresPrecedentesMaj !== null ? $this->formatHeures($heuresPrecedentesMaj) : '',
            'vh_eqtd_n' => $heuresCourantesMaj,
            'vh_ecart_eqtd' => $ecartMaj,
            'vh_commentaire' => $commentaire,
        ];
    }

    private function formatHeures(float $heures): float|int
    {
        $rounded = round($heures, 2);

        return (float)(int)$rounded === $rounded ? (int)$rounded : $rounded;
    }

    /**
     * @param array<string, string|int|float>|null $volumeData
     */
    private function extractSingleValue(
        string          $key,
        DpeParcours     $dpeParcours,
        ?Parcours       $parcours,
        ?Formation      $formation,
        ExportV2Context $context,
        ?array          $volumeData,
    ): string|int|float
    {
        if (str_starts_with($key, 'regime_')) {
            $regimeKey = substr($key, 7);
            $parcoursRegimes = $parcours?->getRegimeInscriptionValues() ?? [];

            return in_array($regimeKey, $parcoursRegimes, true) ? 'X' : '';
        }

        if (str_starts_with($key, 'semestre_')) {
            $ordreTarget = (int)substr($key, 9);
            if (!$parcours instanceof Parcours || $ordreTarget < 1) {
                return '';
            }
            foreach ($parcours->getSemestreParcours() as $semestreParcours) {
                if ($semestreParcours->getOrdre() === $ordreTarget) {
                    return ($semestreParcours->getSemestre()?->isNonDispense() || !$semestreParcours->isOuvert())
                        ? 'Fermé'
                        : 'Ouvert';
                }
            }

            return '';
        }

        if ($volumeData !== null && str_starts_with($key, 'vh_') && array_key_exists($key, $volumeData)) {
            return $volumeData[$key];
        }

        return match ($key) {
            'formation_sigle' => $formation?->getSigle() ?? '',
            'formation_rncp' => $this->resolveRncp($parcours, $formation),
            'formation_in_rncp' => $formation?->isInRncp() ? 'Oui' : 'Non',
            'formation_niveau_entree' => $this->resolveNiveauEntree($formation, $context),
            'formation_niveau_sortie' => $this->resolveNiveauSortie($formation, $context),
            'formation_localisations' => $this->resolveFormationLocalisations($formation),
            'formation_composantes_inscription' => $this->resolveComposantesInscription($formation),
            'formation_etat_reconduction' => $formation?->getEtatReconduction()?->getLibelle() ?? '',
            'formation_pv_conseil' => $this->hasFormationPv($formation, $context) ? 'Oui' : 'Non',

            'parcours_sigle' => $parcours?->getSigle() ?? '',
            'parcours_code_apogee' => $parcours?->getCodeApogee() ?? '',
            'parcours_alternance' => $parcours?->isAlternance() ? 'Oui' : 'Non',
            'parcours_modalites_enseignement' => $this->resolveModalitesEnseignement($parcours, $context),
            'parcours_modalites_alternance' => $this->baseRowBuilder->cleanText(
                $parcours?->getModalitesAlternance() ?: $formation?->getModalitesAlternance()
            ),
            'parcours_rythme' => $this->resolveRythme($parcours, $formation),
            'parcours_codes_rome' => $parcours instanceof Parcours ? implode(', ', $parcours->getCodesRomeNormalized()) : '',
            'parcours_stage' => $parcours?->isHasStage() ? 'Oui' : 'Non',
            'parcours_stage_heures' => $parcours?->getNbHeuresStages() ?? '',
            'parcours_stage_texte' => $this->baseRowBuilder->cleanText($parcours?->getStageText()),
            'parcours_projet' => $parcours?->isHasProjet() ? 'Oui' : 'Non',
            'parcours_projet_heures' => $parcours?->getNbHeuresProjet() ?? '',
            'parcours_projet_texte' => $this->baseRowBuilder->cleanText($parcours?->getProjetText()),
            'parcours_memoire' => $parcours?->isHasMemoire() ? 'Oui' : 'Non',
            'parcours_memoire_texte' => $this->baseRowBuilder->cleanText($parcours?->getMemoireText()),
            'parcours_situation_pro' => $parcours?->isHasSituationPro() ? 'Oui' : 'Non',
            'parcours_situation_pro_heures' => $parcours?->getNbHeuresSituationPro() ?? '',
            'parcours_situation_pro_texte' => $this->baseRowBuilder->cleanText($parcours?->getSituationProText()),
            'parcours_objectifs' => $this->baseRowBuilder->cleanText(
                $parcours?->getObjectifsParcours() ?: $formation?->getObjectifsFormation()
            ),
            'parcours_contenu' => $this->baseRowBuilder->cleanText(
                $parcours?->getContenuFormation() ?: $formation?->getContenuFormation()
            ),
            'parcours_resultats_attendus' => $this->baseRowBuilder->cleanText(
                $parcours?->getResultatsAttendus() ?: $formation?->getResultatsAttendus()
            ),
            'parcours_prerequis' => $this->baseRowBuilder->cleanText($parcours?->getPrerequis()),
            'parcours_poursuites' => $this->baseRowBuilder->cleanText($parcours?->getPoursuitesEtudes()),
            'parcours_debouches' => $this->baseRowBuilder->cleanText($parcours?->getDebouches()),

            'dpe_ouverture' => $dpeParcours->getEtatReconduction()?->getLibelle() ?? '',
            'dpe_validation' => $this->resolveEtatValidation($dpeParcours),
            'dpe_remplissage' => $parcours instanceof Parcours ? round($parcours->getRemplissage()->calcul(), 1) : 0,
            'dpe_date_conseil' => $this->resolveHistoriqueDate($parcours, $context, ['conseil', 'soumis_conseil']),
            'dpe_date_cfvu' => $this->resolveHistoriqueDate($parcours, $context, ['cfvu', 'soumis_cfvu']),
            'dpe_version' => $dpeParcours->getVersion() ?? '',

            'resp_mention_nom' => $formation?->getResponsableMention()?->getDisplay() ?? '',
            'resp_mention_email' => $formation?->getResponsableMention()?->getEmail() ?? '',
            'resp_mention_login' => $formation?->getResponsableMention()?->getUsername() ?? '',
            'co_resp_mention_nom' => $formation?->getCoResponsable()?->getDisplay() ?? '',
            'co_resp_mention_email' => $formation?->getCoResponsable()?->getEmail() ?? '',
            'co_resp_mention_login' => $formation?->getCoResponsable()?->getUsername() ?? '',
            'resp_parcours_nom' => $parcours?->getRespParcours()?->getDisplay() ?? '',
            'resp_parcours_email' => $parcours?->getRespParcours()?->getEmail() ?? '',
            'resp_parcours_login' => $parcours?->getRespParcours()?->getUsername() ?? '',
            'co_resp_parcours_nom' => $parcours?->getCoResponsable()?->getDisplay() ?? '',
            'co_resp_parcours_email' => $parcours?->getCoResponsable()?->getEmail() ?? '',
            'co_resp_parcours_login' => $parcours?->getCoResponsable()?->getUsername() ?? '',

            'id_formation' => $formation?->getId() ?? '',
            'id_parcours' => $parcours?->getId() ?? '',
            'id_dpe_parcours' => $dpeParcours->getId() ?? '',
            default => '',
        };
    }

    private function resolveRncp(?Parcours $parcours, ?Formation $formation): string
    {
        $rncp = $parcours?->getCodeRNCP();
        if ($rncp === null || trim($rncp) === '') {
            $rncp = $formation?->getCodeRNCP() ?? '';
        }

        return $rncp;
    }

    private function resolveNiveauEntree(?Formation $formation, ExportV2Context $context): string
    {
        if (!$formation instanceof Formation) {
            return '';
        }
        $key = $formation->getNiveauEntreeValue();

        return $key !== null
            ? ($context->niveauxLabels[$key] ?? $formation->getNiveauEntree()?->libelle() ?? $key)
            : '';
    }

    private function resolveNiveauSortie(?Formation $formation, ExportV2Context $context): string
    {
        if (!$formation instanceof Formation) {
            return '';
        }
        $key = $formation->getNiveauSortieValue();

        return $key !== null
            ? ($context->niveauxLabels[$key] ?? $formation->getNiveauSortie()?->libelle() ?? $key)
            : '';
    }

    private function resolveFormationLocalisations(?Formation $formation): string
    {
        if (!$formation instanceof Formation) {
            return '';
        }
        $villes = [];
        foreach ($formation->getLocalisationMention() as $ville) {
            $libelle = trim((string)($ville->getLibelle() ?? ''));
            if ($libelle !== '') {
                $villes[] = $libelle;
            }
        }

        return implode(', ', array_values(array_unique($villes)));
    }

    private function resolveComposantesInscription(?Formation $formation): string
    {
        if (!$formation instanceof Formation) {
            return '';
        }
        $labels = [];
        foreach ($formation->getComposantesInscription() as $composante) {
            $libelle = trim((string)($composante->getLibelle() ?? ''));
            if ($libelle !== '') {
                $labels[] = $libelle;
            }
        }

        return implode(', ', array_values(array_unique($labels)));
    }

    private function hasFormationPv(?Formation $formation, ExportV2Context $context): bool
    {
        $formationId = $formation?->getId();

        return $formationId !== null && ($context->formationsWithPv[$formationId] ?? false);
    }

    private function resolveModalitesEnseignement(?Parcours $parcours, ExportV2Context $context): string
    {
        if (!$parcours instanceof Parcours) {
            return '';
        }
        $key = \App\Referentiel\ModaliteEnseignement::normalize($parcours->getModalitesEnseignementValue());

        return $key !== null
            ? ($context->modalitesLabels[$key] ?? $parcours->getModalitesEnseignement()?->libelle() ?? $key)
            : '';
    }

    private function resolveRythme(?Parcours $parcours, ?Formation $formation): string
    {
        $rythme = $parcours?->getRythmeFormation()?->getLibelle()
            ?: ($parcours?->getRythmeFormationTexte()
                ?: ($formation?->getRythmeFormation()?->getLibelle() ?: $formation?->getRythmeFormationTexte()));

        return $this->baseRowBuilder->cleanText($rythme);
    }

    private function resolveEtatValidation(DpeParcours $dpeParcours): string
    {
        $etatKey = array_key_first($dpeParcours->getEtatValidation());
        if ($etatKey === null) {
            return '';
        }

        return EtatDpeEnum::tryFrom((string)$etatKey)?->libelle() ?? (string)$etatKey;
    }

    /**
     * @param list<string> $stepKeys
     */
    private function resolveHistoriqueDate(?Parcours $parcours, ExportV2Context $context, array $stepKeys): string
    {
        $parcoursId = $parcours?->getId();
        $histoMap = $parcoursId !== null ? ($context->historiquesParcours[$parcoursId] ?? []) : [];

        foreach ($stepKeys as $step) {
            if (isset($histoMap[$step])) {
                return $histoMap[$step]->getDate()?->format('d/m/Y') ?? 'Non validé';
            }
        }

        return 'Non validé';
    }
}
