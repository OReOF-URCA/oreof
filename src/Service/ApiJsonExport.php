<?php

namespace App\Service;

use App\Classes\GetHistorique;
use App\Entity\CampagneCollecte;
use App\Entity\DpeParcours;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Entity\ParcoursVersioning;
use App\Enums\CampagnePublicationTagEnum;
use App\Enums\TypeModificationDpeEnum;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class ApiJsonExport
{

    private EntityManagerInterface $entityManager;

    private GetHistorique $getHistorique;

    private UrlGeneratorInterface $router;

    public function __construct(
        EntityManagerInterface $entityManager,
        GetHistorique $getHistorique,
        UrlGeneratorInterface $router,
    )
    {
        $this->entityManager = $entityManager;
        $this->getHistorique = $getHistorique;
        $this->router = $router;
    }

    public function generateApiVersioning(
        string $hostname,
        ?SymfonyStyle $io = null,
        ?LheoXML $lheoXmlService = null,
        ?LheoXMLv2 $lheoV2 = null,
        bool      $isV2 = false,
    ): array
    {
        $dataJSON = [];
        $urlPrefix = "https://" . $hostname;

        $countParcoursCampagneActuelle = 0;

        $countParcoursCampagneSuivante = 0;

        $campagneCourante = $this->entityManager->getRepository(CampagneCollecte::class)
            ->findOneBy(['publicationTag' => CampagnePublicationTagEnum::ANNEE_COURANTE->value]);

        $campagneSuivante = $this->entityManager->getRepository(CampagneCollecte::class)
            ->findOneBy(['publicationTag' => CampagnePublicationTagEnum::ANNEE_SUIVANTE->value]);

        $etatReconductionCampagneSuivante = [
            TypeModificationDpeEnum::OUVERT,
            TypeModificationDpeEnum::NON_OUVERTURE_CFVU,
            TypeModificationDpeEnum::NON_OUVERTURE_SES,
            TypeModificationDpeEnum::FERMETURE_DEFINITIVE,
            TypeModificationDpeEnum::MODIFICATION_TEXTE,
            TypeModificationDpeEnum::MODIFICATION_MCCC_TEXTE
        ];

        /**
         * Filtrage sur la campagne de collecte en cours (ANNEE COURANTE) (N)
         */
        if ($campagneCourante && $campagneCourante->isEnablePublication()) {
            $formationArray = $this->entityManager->getRepository(Formation::class)->findAll();
            $formationArray = array_filter($formationArray, function ($f) use ($campagneCourante) {
                $parcoursCampagneActuelle = array_filter($f->getParcours()->toArray(),
                    function ($p) use ($campagneCourante) {
                        $dpeParcours = $p->getDpeParcours()?->last();
                        if ($dpeParcours instanceof DpeParcours) {
                            return $dpeParcours->getCampagneCollecte()?->getId() === $campagneCourante->getId();
                        }
                        return false;
                    }
                );
                return count($parcoursCampagneActuelle) > 0;
            });

            $io?->writeln('Génération de l\'année en cours (N)...');
            $io?->progressStart(count($formationArray));
            foreach ($formationArray as $formation) {
                $dateValidationFormation = [];
                $tParcours = [];
                /** @var Parcours $parcours */
                foreach ($formation->getParcours() as $parcours) {
                    $dpeParcours = $parcours->getDpeParcours()?->last();
                    if (
                        !$dpeParcours instanceof DpeParcours
                        || $dpeParcours->getCampagneCollecte()?->getId() !== $campagneCourante->getId()
                    ) {
                        continue;
                    }

                    $isClassique = $formation->isClassique();

                    if ($isV2 === false) {
                        $lastVersion = $this->entityManager->getRepository(ParcoursVersioning::class)
                            ->findLastCfvuVersion($parcours);
                        $hasLastVersion = count($lastVersion) > 0;
                        $checkIsValidCurrentYearParcours = $isClassique
                            && $dpeParcours->isOffrePubliee()
                            && ($lheoXmlService === null || $lheoXmlService->isValidLHEO($parcours))
                            && $hasLastVersion;
                    } else {
                        $checkIsValidCurrentYearParcours = $dpeParcours->isOffrePubliee()
                            && ($lheoV2 === null || $lheoV2->isValidLHEO($parcours));
                    }

                    if ($checkIsValidCurrentYearParcours) {
                        $libelle = $parcours->getDisplay();

                        $parcoursData = [
                            'id_old' => $parcours->getParcoursOrigineCopie()?->getId(),
                            'id' => $parcours->getId(),
                            'libelle' => $libelle,
                            'url' => $isV2
                                ? $urlPrefix . $this->router->generate(
                                    'api_site_web_v2_parcours_cfvu_valid',
                                    ['parcours' => $parcours->getId()]
                                )
                                : $urlPrefix . $this->router->generate(
                                    'app_parcours_export_json_urca_cfvu_valid',
                                    ['parcours' => $parcours->getId()]
                                ),
                        ];
                        if ($isV2) {
                            $codesRome = $parcours->getCodesRomeNormalized();
                            $lienCourt = ($parcours->getLienCourt() !== null && $parcours->getLienCourt() !== '') ? $parcours->getLienCourt() : '';

                            $parcoursData['annee'] = $campagneCourante->getAnnee();
                            $parcoursData['uuid_parcours'] = $this->getUuidForParcours($parcours);
                            $parcoursData['lien-court'] = $lienCourt;
                            $parcoursData['metadata'] = [
                                'code-rome' => $codesRome,
                            ];
                        }
                        $tParcours[] = $parcoursData;

                        foreach ([
                                     $dpeParcours->getDatePublicationMaquettes(),
                                     $dpeParcours->getDatePublicationOffre(),
                                     $this->getHistorique->getHistoriqueParcoursLastStep($dpeParcours, 'publie_maquettes')?->getDate(),
                                     $this->getHistorique->getHistoriqueParcoursLastStep($dpeParcours, 'publie_offre')?->getDate(),
                                     $this->getHistorique->getHistoriqueParcoursLastStep($dpeParcours, 'valide_cfvu')?->getDate(),
                                     $this->getHistorique->getHistoriqueParcoursLastStep($dpeParcours, 'valide_sans_cfvu')?->getDate(),
                                     $this->getHistorique->getHistoriqueParcoursLastStep($dpeParcours, 'valide_ses')?->getDate(),
                                     $this->getHistorique->getHistoriqueParcoursLastStep($dpeParcours, 'valide_a_publier')?->getDate(),
                                 ] as $candidateDate) {
                            if ($candidateDate !== null) {
                                $dateValidationFormation[] = $candidateDate;
                            }
                        }
                        ++$countParcoursCampagneActuelle;
                    }
                }
                // Date de validation : la plus récente des dates de publication de parcours
                if (count($dateValidationFormation) > 0) {
                    usort(
                        $dateValidationFormation,
                        static fn(\DateTimeInterface $a, \DateTimeInterface $b): int => $b->getTimestamp() <=> $a->getTimestamp()
                    );
                    $dateValidationFormation = $dateValidationFormation[0];
                } else {
                    $dateValidationFormation = null;
                }

                if (count($tParcours) > 0) {
                    $forma = [
                        'id_old' => $formation->getFormationOrigineCopie()?->getId(),
                        'id' => $formation->getId(),
                        'libelle' => $formation->getDisplayLong(),
                        'parcours' => $tParcours,
                        'dateValidation' => $dateValidationFormation?->format('Y-m-d H:i:s') ?? null,
                    ];
                    if ($isV2) {
                        $forma['uuid_formation'] = $this->getUuidForFormation($formation);
                    }
                    /*
                    if($isV2){
                        $forma['logos-formation'] = $this->getFormationLogosArrayApiV2($formation, $urlPrefix);
                    }
                    */
                    $dataJSON[] = $forma;
                }

                $io?->progressAdvance();
            }
            $io?->progressFinish();
        }

        /**
         * Filtrage sur la campagne de collecte suivante (ANNEE SUIVANTE) (N + 1)
         */
        if ($campagneSuivante && $campagneSuivante->isEnablePublication()) {
            $formationArray = $this->entityManager->getRepository(Formation::class)->findAll();
            $formationArray = array_filter($formationArray,
                function ($f) use ($campagneSuivante, $etatReconductionCampagneSuivante) {
                    $parcoursCampagneSuivante = array_filter($f->getParcours()->toArray(),
                        function ($p) use ($campagneSuivante, $etatReconductionCampagneSuivante) {
                            $dpeParcours = $p->getDpeParcours()?->last();
                            if ($dpeParcours instanceof DpeParcours) {
                                return $dpeParcours->getCampagneCollecte()?->getId() === $campagneSuivante->getId()
                                    && in_array($dpeParcours->getEtatReconduction(), $etatReconductionCampagneSuivante);
                            }
                        });

                    return count($parcoursCampagneSuivante) > 0;
                }
            );

            $io?->writeln('Génération de l\'année suivante (N + 1)...');
            $io?->progressStart(count($formationArray));
            foreach ($formationArray as $formationAnneeSuivante) {
                $addedParcours = [];
                foreach ($formationAnneeSuivante->getParcours() as $parcoursAnneeSuivante) {
                    if ($isV2 === false) {
                        $checkIsValidNextYearParcours = $lheoXmlService === null || $lheoXmlService->isValidLHEO($parcoursAnneeSuivante);
                        if (($parcoursAnneeSuivante?->getFormation()?->isClassique() ?? false) === false) {
                            $checkIsValidNextYearParcours = false;
                        }
                    } else {
                        $checkIsValidNextYearParcours = $lheoV2 === null || $lheoV2->isValidLHEO($parcoursAnneeSuivante);
                    }
                    if ($checkIsValidNextYearParcours) {
                        $dpeParcoursToAdd = $parcoursAnneeSuivante->getDpeParcours()?->last();
                        if ($dpeParcoursToAdd instanceof DpeParcours) {
                            if (in_array($dpeParcoursToAdd->getEtatReconduction(), $etatReconductionCampagneSuivante)) {
                                $parcoursDataNext = [
                                    'id_old' => $parcoursAnneeSuivante->getParcoursOrigineCopie()?->getId(),
                                    'id' => $parcoursAnneeSuivante->getId(),
                                    'libelle' => $parcoursAnneeSuivante->getDisplay(),
                                    'url' => $isV2
                                        ? $urlPrefix . $this->router->generate('api_site_web_v2_parcours_annee_suivante_light',
                                            ['parcours' => $parcoursAnneeSuivante->getId()])
                                        : $urlPrefix . $this->router->generate(
                                            'app_parcours_export_json_urca_annee_suivante_light',
                                            ['parcours' => $parcoursAnneeSuivante->getId()]
                                    )
                                ];
                                if ($isV2) {
                                    $codesRomeNext = $parcoursAnneeSuivante->getCodesRomeNormalized();
                                    $lienCourtNext = ($parcoursAnneeSuivante->getLienCourt() !== null && $parcoursAnneeSuivante->getLienCourt() !== '') ? $parcoursAnneeSuivante->getLienCourt() : '';
                                    $parcoursDataNext['annee'] = $campagneSuivante->getAnnee();
                                    $parcoursDataNext['uuid_parcours'] = $this->getUuidForParcours($parcoursAnneeSuivante);
                                    $parcoursDataNext['lien-court'] = $lienCourtNext;
                                    $parcoursDataNext['metadata'] = [
                                        'code-rome' => $codesRomeNext,
                                    ];
                                }
                                $addedParcours[] = $parcoursDataNext;
                            }
                        }

                        ++$countParcoursCampagneSuivante;
                    }
                }
                if (count($addedParcours) > 0) {
                    $formationAppend = [
                        'id_old' => $formationAnneeSuivante->getFormationOrigineCopie()?->getId(),
                        'id' => $formationAnneeSuivante->getId(),
                        'libelle' => $formationAnneeSuivante->getDisplayLong(),
                        'parcours' => $addedParcours,
                        'dateValidation' => (new DateTime('2025-12-15'))->format('Y-m-d H:i:s'),
                    ];
                    if ($isV2) {
                        $formationAppend['uuid_formation'] = $this->getUuidForFormation($formationAnneeSuivante);
                    }
                    /*
                    if($isV2){
                        $formationAppend['logos-formation'] = $this->getFormationLogosArrayApiV2($formationAnneeSuivante, $urlPrefix);
                    }
                    */
                    $dataJSON[] = $formationAppend;
                }

                $io?->progressAdvance();
            }
            $io?->progressFinish();
        }

        if ($campagneCourante && !$campagneCourante->isEnablePublication()) {
            $io?->writeln("La publication n'est pas activée pour l'année courante (N).");
        }
        if ($campagneSuivante && !$campagneSuivante->isEnablePublication()) {
            $io?->writeln("La publication n'est pas activée pour l'année suivante (N + 1).");
        }
        $io?->writeln($countParcoursCampagneActuelle . ' Parcours de la Campagne Actuelle (N) ont été ajoutés à l\'API');
        $io?->writeln($countParcoursCampagneSuivante . ' Parcours de la Campagne Suivante (N + 1) ont été ajoutés à l\'API');
        if ($campagneCourante === null) {
            $io?->writeln('Aucune campagne courante (N) n\'a été trouvée en base de données.');
        }
        if ($campagneSuivante === null) {
            $io?->writeln('Aucune campagne suivante (N + 1) n\'a été trouvée en base de données.');
        }

        return $dataJSON;
    }

    /**
     * Returns the stable API identifier of a parcours across annual copies.
     * The oldest parcours in the copy chain is used as the UUID.
     */
    private function getUuidForParcours(Parcours $parcours): int
    {
        $oldestVersion = $parcours;

        while ($oldestVersion->getParcoursOrigineCopie() !== null) {
            $oldestVersion = $oldestVersion->getParcoursOrigineCopie();
        }

        return $oldestVersion->getId();
    }

    /**
     * Returns the stable API identifier of a formation across annual copies.
     * The oldest formation in the copy chain is used as the UUID.
     */
    private function getUuidForFormation(Formation $formation): int
    {
        $oldestVersion = $formation;

        while ($oldestVersion->getFormationOrigineCopie() !== null) {
            $oldestVersion = $oldestVersion->getFormationOrigineCopie();
        }

        return $oldestVersion->getId();
    }

    /*
    private function getFormationLogosArrayApiV2(Formation $formation, string $urlPrefix) {
        $result = [];
        foreach($formation->getLogo() ?? [] as $logoFile) {
            $result[] = [
                'image_data' => $urlPrefix . $this->router->generate(
                    'app_formation_logo',
                    [
                        'slug' => $formation->getSlug(), 'filename' => $logoFile
                    ],
                    UrlGeneratorInterface::ABSOLUTE_URL
                ),
                'image_type' => mime_content_type(
                    $this->secureUploadService->resolveStoredFilePath('logos', $logoFile)
                )
            ];
        }
        return $result;
    }
    */
}
