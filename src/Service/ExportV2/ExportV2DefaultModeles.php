<?php

declare(strict_types=1);

namespace App\Service\ExportV2;

use App\Entity\ExportV2Modele;
use App\Repository\ExportV2ModeleRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ExportV2DefaultModeles
{
    public function __construct(
        private ExportV2ColumnCatalog $columnCatalog,
    )
    {
    }

    public function seedMissing(EntityManagerInterface $entityManager, ExportV2ModeleRepository $repository): int
    {
        $created = 0;
        foreach ($this->getDefinitions() as $def) {
            if ($repository->findOneByCode($def['code']) instanceof ExportV2Modele) {
                continue;
            }

            $modele = (new ExportV2Modele())
                ->setCode($def['code'])
                ->setLibelle($def['libelle'])
                ->setDescription($def['description'])
                ->setVisibilite($def['visibilite'])
                ->setDefaultAlternanceOnly($def['defaultAlternanceOnly'])
                ->setColumnKeys($def['columnKeys']);

            $entityManager->persist($modele);
            ++$created;
        }

        if ($created > 0) {
            $entityManager->flush();
        }

        return $created;
    }

    /**
     * @return list<array{
     *     code: string,
     *     libelle: string,
     *     description: string,
     *     visibilite: string,
     *     defaultAlternanceOnly: bool,
     *     columnKeys: list<string>
     * }>
     */
    public function getDefinitions(): array
    {
        return [
            [
                'code' => 'synthese',
                'libelle' => 'Synthèse offre de formation',
                'description' => 'Vue d\'ensemble des parcours avec statut DPE, validations, responsables et identifiants.',
                'visibilite' => ExportV2Modele::VISIBILITE_ETABLISSEMENT,
                'defaultAlternanceOnly' => false,
                'columnKeys' => $this->columnCatalog->getColumnKeysForLegacyBlocks(['statut_dpe', 'responsables', 'identifiants']),
            ],
            [
                'code' => 'regime',
                'libelle' => 'Régimes & RNCP',
                'description' => 'Codes RNCP, alternance et matrice dynamique des régimes d\'inscription.',
                'visibilite' => ExportV2Modele::VISIBILITE_ETABLISSEMENT,
                'defaultAlternanceOnly' => false,
                'columnKeys' => $this->columnCatalog->getColumnKeysForLegacyBlocks(['statut_dpe', 'responsables', 'regimes_rncp', 'identifiants']),
            ],
            [
                'code' => 'responsables',
                'libelle' => 'Responsables & contacts',
                'description' => 'Annuaire des responsables et co-responsables de mentions et de parcours.',
                'visibilite' => ExportV2Modele::VISIBILITE_ETABLISSEMENT,
                'defaultAlternanceOnly' => false,
                'columnKeys' => $this->columnCatalog->getColumnKeysForLegacyBlocks(['responsables', 'identifiants']),
            ],
            [
                'code' => 'semestres_ouverts',
                'libelle' => 'Semestres ouverts / fermés',
                'description' => 'État d\'ouverture des semestres S1 à S6 par parcours et validation DPE.',
                'visibilite' => ExportV2Modele::VISIBILITE_ETABLISSEMENT,
                'defaultAlternanceOnly' => false,
                'columnKeys' => $this->columnCatalog->getColumnKeysForLegacyBlocks(['statut_dpe', 'responsables', 'semestres_ouverts', 'identifiants']),
            ],
            [
                'code' => 'volume_horaire',
                'libelle' => 'Volumes horaires (N / N-1)',
                'description' => 'Comparaison des heures étudiant et EqTD majorées entre la campagne courante et N-1.',
                'visibilite' => ExportV2Modele::VISIBILITE_ETABLISSEMENT,
                'defaultAlternanceOnly' => false,
                'columnKeys' => $this->columnCatalog->getColumnKeysForLegacyBlocks(['volumes_horaires', 'identifiants']),
            ],
            [
                'code' => 'cfvu',
                'libelle' => 'Tableau CFVU',
                'description' => 'Suivi de validation conseil / CFVU, présence du PV, remplissage et responsables.',
                'visibilite' => ExportV2Modele::VISIBILITE_ADMIN_SES,
                'defaultAlternanceOnly' => false,
                'columnKeys' => $this->columnCatalog->getColumnKeysForLegacyBlocks(['statut_dpe', 'responsables', 'identifiants']),
            ],
            [
                'code' => 'seip',
                'libelle' => 'Tableau SEIP',
                'description' => 'Modalités d\'enseignement, stages, projets tutorés, TER/mémoires et situations professionnelles.',
                'visibilite' => ExportV2Modele::VISIBILITE_ADMIN_SES,
                'defaultAlternanceOnly' => false,
                'columnKeys' => $this->columnCatalog->getColumnKeysForLegacyBlocks(['seip', 'identifiants']),
            ],
            [
                'code' => 'carif',
                'libelle' => 'CARIF / Alternance',
                'description' => 'Extraction dédiée aux parcours en alternance : textes descriptifs, RNCP, rythme et contacts.',
                'visibilite' => ExportV2Modele::VISIBILITE_ADMIN_SES,
                'defaultAlternanceOnly' => true,
                'columnKeys' => $this->columnCatalog->getColumnKeysForLegacyBlocks(['regimes_rncp', 'textes_carif', 'responsables', 'identifiants']),
            ],
            [
                'code' => 'complet',
                'libelle' => 'Extraction complète (parcours)',
                'description' => 'Toutes les colonnes disponibles sur l\'offre de formation au niveau parcours.',
                'visibilite' => ExportV2Modele::VISIBILITE_ADMIN_SES,
                'defaultAlternanceOnly' => false,
                'columnKeys' => $this->columnCatalog->getAllColumnKeys(),
            ],
        ];
    }
}
