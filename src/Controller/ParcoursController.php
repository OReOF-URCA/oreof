<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Controller/ParcoursController.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 17/03/2023 22:08
 */

namespace App\Controller;

use App\Classes\GetDpeParcours;
use App\Classes\JsonReponse;
use App\Classes\ParcoursDupliquer;
use App\DTO\TranslatableKey;
use App\Entity\CampagneCollecte;
use App\Entity\DpeDemande;
use App\Entity\DpeParcours;
use App\Entity\FicheMatiere;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Entity\ParcoursVersioning;
use App\Entity\User;
use App\Entity\Constantes;
use App\Entity\TypeDiplome;
use App\Enums\EtatDpeEnum;
use App\Enums\TypeModificationDpeEnum;
use App\Enums\TypeParcoursEnum;
use App\Events\AddCentreParcoursEvent;
use App\Exception\FileUploadException;
use App\Form\ParcoursType;
use App\Repository\ElementConstitutifRepository;
use App\Repository\ParcoursRepository;
use App\Repository\ProfilRepository;
use App\Service\LheoErrorTranslator;
use App\Service\LheoXML;
use App\Service\LheoXMLv2;
use App\Service\VersioningParcours;
use App\Utils\JsonRequest;
use App\Utils\TurboStreamResponseFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use JsonException;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

#[Route('/parcours')]
class ParcoursController extends BaseController
{
    public function __construct(
        private WorkflowInterface $dpeParcoursWorkflow,
        private readonly EntityManagerInterface $entityManager,
        private readonly \App\Service\SecureUploadService $secureUploadService,
    ) {
    }

    #[Route('/new/{formation}', name: 'app_parcours_new', methods: ['GET', 'POST'])]
    public function new(
        TurboStreamResponseFactory $turboStreamResponseFactory,
        ProfilRepository $profRepository,
        EventDispatcherInterface $eventDispatcher,
        Request                  $request,
        ParcoursRepository       $parcoursRepository,
        Formation                $formation
    ): Response {
//        $this->denyAccessUnlessGranted('EDIT', [
//            'route' => 'app_formation',
//            'subject' => $formation
//        ]);

        $parent = null;
        $parcour = new Parcours($formation);
        if ($request->query->has('parent') && $request->query->get('parent') !== 'null') {
            $parent = $parcoursRepository->find($request->query->get('parent'));
            if (null === $parent) {
                throw $this->createNotFoundException();
            }
            $parcour->setParcoursParent($parent);
        }

        $parcour->setModalitesEnseignement(null);

        $typeDiplome = $formation->getTypeDiplome();
        if ($typeDiplome !== null && $typeDiplome->isClassique() === false) {
            return $this->redirectToRoute('app_formulaire_generique_new');
        }

        $form = $this->createForm(ParcoursType::class, $parcour, [
            'formation' => $formation,
            'action' => $this->generateUrl('app_parcours_new', [
                'formation' => $formation->getId(),
                'parent' => $parent?->getId(),
            ]),
            'isAdmin' => $this->isGranted('ROLE_ADMIN'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $logoFiles = $form->get('logo')->getData();
            if ($logoFiles) {
                $hasFormatError = false;
                $hasSizeError = false;
                foreach ($logoFiles as $logoFile) {
                    try {
                        $uploaded = $this->secureUploadService->upload($logoFile, 'logos');
                        $parcour->addLogo($uploaded->getStoredFilename());
                    } catch (FileUploadException $e) {
                        if (str_contains($e->getMessage(), 'volumineux')) {
                            $hasSizeError = true;
                        } else {
                            $hasFormatError = true;
                        }
                    }
                }
                if ($hasSizeError) {
                    $this->addFlashBag(Constantes::FLASHBAG_ERROR, 'Un ou plusieurs fichier(s) est/sont trop lourd(s) (10 Mo max)');
                }
                if ($hasFormatError) {
                    $this->addFlashBag(Constantes::FLASHBAG_ERROR, 'Un ou plusieurs fichier(s) n\'est/ne sont pas au bon format (PNG/JPEG/JPG uniquement)');
                }
            }
            $dpeParcours = new DpeParcours();
            $dpeParcours->setParcours($parcour);
            $dpeParcours->setFormation($formation);
            $dpeParcours->setCampagneCollecte($this->getCampagneCollecte());
            $dpeParcours->setVersion('0.1');
            $dpeParcours->setEtatReconduction(TypeModificationDpeEnum::MODIFICATION_MCCC_TEXTE);
            $this->dpeParcoursWorkflow->apply($dpeParcours, 'initialiser');
            $dpeParcours->setEtatValidation(['en_cours_redaction_ss_cfvu' => 1]);
            $parcour->addDpeParcour($dpeParcours);

            $this->entityManager->persist($dpeParcours);

            $dpeDemande = new DpeDemande();
            $dpeDemande->setParcours($parcour);
            $dpeDemande->setFormation($formation);
            $dpeDemande->setCampagneCollecte($this->getCampagneCollecte());
            $dpeDemande->setNiveauDemande('P');
            $dpeDemande->setEtatDemande(EtatDpeEnum::en_cours_redaction_ss_cfvu);
            $dpeDemande->setArgumentaireDemande('Création d\'un nouveau parcours');
            $dpeDemande->setNiveauModification(TypeModificationDpeEnum::CREATION);
            $user = $this->getUser();
            if ($user instanceof User) {
                $dpeDemande->setAuteur($user);
            }

            $this->entityManager->persist($dpeDemande);

            $this->entityManager->flush();
            $parcour->addDpeParcour($dpeParcours);
            $parcoursRepository->save($parcour, true);
            $respParcoursProfil = $profRepository->findOneBy(['code' => 'ROLE_RESP_PARCOURS']);
            if (null !== $respParcoursProfil && $parcour->getRespParcours() !== null) {
                $event = new AddCentreParcoursEvent($parcour, $parcour->getRespParcours(), $respParcoursProfil, $this->getCampagneCollecte());
                $eventDispatcher->dispatch($event, AddCentreParcoursEvent::ADD_CENTRE_PARCOURS);
            }

            if ($parcour->getCoResponsable() !== null) {
                $coRespParcoursProfil = $profRepository->findOneBy(['code' => 'ROLE_CO_RESP_PARCOURS']);
                if (null !== $coRespParcoursProfil) {
                    $event = new AddCentreParcoursEvent($parcour, $parcour->getCoResponsable(), $coRespParcoursProfil, $this->getCampagneCollecte());
                    $eventDispatcher->dispatch($event, AddCentreParcoursEvent::ADD_CENTRE_PARCOURS);
                }
            }

            $this->addFlashBag('success', 'Le parcours a été créé');

            return $this->json(true);
        }


        return $turboStreamResponseFactory->streamOpenModalFromTemplates(
            new TranslatableKey('parcours.new.title'),
            new TranslatableKey('parcours.new.description'),
            'parcours/new.html.twig', [
            'parcour' => $parcour,
            'form' => $form->createView(),
            'parent' => $parent,
            'texte' => $parent ? 'option' : 'parcours',
        ],
            '_ui/_footer_submit_cancel.html.twig'
        );
    }

    #[Route('/edit/modal/{parcours}', name: 'app_parcours_edit_modal', methods: ['GET', 'POST'])]
    public function editModal(
        ProfilRepository $profRepository,
        EventDispatcherInterface $eventDispatcher,
        Request                  $request,
        EntityManagerInterface   $entityManager,
        ParcoursRepository       $parcoursRepository,
        Parcours                 $parcours
    ): Response {
        $form = $this->createForm(ParcoursType::class, $parcours, [
            'formation' => $parcours->getFormation(),
            'action' => $this->generateUrl('app_parcours_edit_modal', [
                'parcours' => $parcours->getId(),
            ]),
            'isAdmin' => $this->isGranted('ROLE_ADMIN'),
        ]);
        $parent = $parcours->getParcoursParent();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $uow = $entityManager->getUnitOfWork();
            $uow->computeChangeSets();
            $changeSet = $uow->getEntityChangeSet($parcours);

            if (isset($changeSet['respParcours'])) {
                $profil = $profRepository->findOneBy(['code' => 'ROLE_RESP_PARCOURS']);
                if (null === $profil) {
                    throw $this->createNotFoundException('Profil non existant : ROLE_RESP_PARCOURS');
                }
                // retirer l'ancien resp des centres et droits et envoyer mail
                $event = new AddCentreParcoursEvent($parcours, $changeSet['respParcours'][0], $profil, $this->getCampagneCollecte());
                $eventDispatcher->dispatch($event, AddCentreParcoursEvent::REMOVE_CENTRE_PARCOURS);
                // ajouter le nouveau resp, ajouter centre et droits et envoyer mail
                $event = new AddCentreParcoursEvent($parcours, $changeSet['respParcours'][1], $profil, $this->getCampagneCollecte());
                $eventDispatcher->dispatch($event, AddCentreParcoursEvent::ADD_CENTRE_PARCOURS);
            }

            $logoFiles = $form->get('logo')->getData();
            if ($logoFiles) {
                $hasFormatError = false;
                $hasSizeError = false;
                foreach ($logoFiles as $logoFile) {
                    try {
                        $uploaded = $this->secureUploadService->upload($logoFile, 'logos');
                        $parcours->addLogo($uploaded->getStoredFilename());
                    } catch (FileUploadException $e) {
                        if (str_contains($e->getMessage(), 'volumineux')) {
                            $hasSizeError = true;
                        } else {
                            $hasFormatError = true;
                        }
                    }
                }
                if ($hasSizeError) {
                    $this->addFlashBag(Constantes::FLASHBAG_ERROR, 'Un ou plusieurs fichier(s) est/sont trop lourd(s) (10 Mo max)');
                }
                if ($hasFormatError) {
                    $this->addFlashBag(Constantes::FLASHBAG_ERROR, 'Un ou plusieurs fichier(s) n\'est/ne sont pas au bon format (PNG/JPEG/JPG uniquement)');
                }
            }
            $parcoursRepository->save($parcours, true);

            return $this->json(true);
        }

        return $this->render('parcours/new.html.twig', [
            'parcour' => $parcours,
            'form' => $form->createView(),
            'texte' => $parent ? 'option' : 'parcours',
        ]);
    }

    #[Route('/supprimer/{id}', name: 'app_parcours_delete', methods: ['GET'])]
    public function delete(
        Parcours $parcour,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->redirectToRoute('parcours_v2_supprimer', ['parcours' => $parcour->getId()]);
    }

    #[Route('/{id}/confirmation', name: 'app_parcours_delete_confirm', methods: ['GET', 'POST'])]
    public function deleteConfirmation(
        Parcours $parcour,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->redirectToRoute('parcours_v2_supprimer', ['parcours' => $parcour->getId()]);
    }



    #[Route('/{parcours}/maquette_iframe', name: 'app_parcours_maquette_iframe')]
    public function getMaquetteIframe(
        VersioningParcours $versioningParcours,
        Parcours                     $parcours,
        EntityManagerInterface       $em,
    ): Response {

        return $this->getValidatedMaquetteIframe($parcours, $versioningParcours, $em);
    }

    #[Route('/{parcours}/versioning/maquette_iframe', 'app_versioning_parcours_maquette_iframe')]
    public function getValidatedMaquetteIframe(
        Parcours $parcours,
        VersioningParcours $versioningParcours,
        EntityManagerInterface $entityManager
    ) : Response {
        $lastVersion = $entityManager
            ->getRepository(ParcoursVersioning::class)
            ->findLastCfvuVersion($parcours)[0] ?? false;

        if($lastVersion) {
            $dto = $versioningParcours->loadParcoursFromVersion($lastVersion)['dto'];

            $ficheMatiereRepo = $entityManager->getRepository(FicheMatiere::class);

            return $this->render('parcours/maquette_iframe.html.twig', [
                'parcours' => $dto,
                'parcoursData' => $parcours,
                'ficheMatiereRepo' => $ficheMatiereRepo,
                'isVersioning' => true
            ]);
        }

        return $this->render('parcours/maquette_iframe.html.twig', [
            'parcours' => false
        ]);
    }

    #[Route('/{parcours}/export-xml-lheo', name: 'app_parcours_export_xml_lheo')]
    public function getXmlLheoFromParcours(Parcours $parcours, LheoXML $lheoXML): Response
    {
        $xml = $lheoXML->generateLheoXMLFromParcours($parcours, true);
        // Validation
        libxml_use_internal_errors(true);
        $isValid = $lheoXML->validateLheoSchema($xml);
        $xml_errors = [];
        if (!$isValid) {
            foreach (libxml_get_errors() as $error) {
                $xml_errors[] = $lheoXML->decodeErrorMessages($error->message);
            }
        }
        libxml_clear_errors();
        // Si le XML généré est valide, on le renvoie
        if ($isValid) {
            return new Response($xml, 200, ['Content-Type' => 'application/xml']);
        } // Sinon, on avertit le client
        else {
            return $this->render('lheo/error.html.twig', [
                'errors' => $xml_errors
            ]);
        }
    }

    #[Route('/{parcours}/export-json-urca', name: 'app_parcours_export_json_urca')]
    public function getJsonExportUrca(
        Parcours            $parcours,
    ): Response {
        $typeDiplome = $parcours->getFormation()?->getTypeDiplome();

        if ($typeDiplome === null) {
            throw $this->createNotFoundException('Type de diplôme non trouvé pour le parcours.');
        }

        $typeD = $this->typeDiplomeResolver->fromTypeDiplome($typeDiplome);

        $ects = $typeD->calcul($parcours)->heuresEctsFormation->sommeFormationEcts;

        // Gestion de la localisation
        // Vide par défaut : -
        $localisationMetadata = ["-"];
        // Si l'on a une ville sur le parcours
        $loc = $parcours->getLocalisation();
        if ($loc !== null && $loc->getLibelle() !== null) {
            $localisationMetadata = [$loc->getLibelle()];
        }
        // Sinon on prend au niveau de la composante
        else {
            $villes = $parcours->getFormation()->getLocalisationMention();
            if (!$villes->isEmpty()) {
                $localisationMetadata = array_map(
                    fn ($ville) => $ville->getLibelle(),
                    $villes->toArray()
                );
            }
        }

        // Gestion de 'faculte-ecole-institut'
        // ---> Il peut y avoir plusieurs composantes d'inscription au niveau de la formation
        // "-" par défaut
        $faculteEcoleInstitut = ["-"];
        // Si on a au niveau du parcours
        $ci = $parcours->getComposanteInscription();
        if ($ci !== null && $ci->getLibelle() !== null) {
            if ($ci->getComposanteParent() === null) {
                $faculteEcoleInstitut = [$ci->getLibelle()];
            } else {
                $faculteEcoleInstitut = [$ci->getComposanteParent()->getLibelle()];
            }
        }
        // Sinon, on prend les composantes d'inscription de la formation
        else {
            $formation = $parcours->getFormation();
            if ($formation !== null && count($formation->getComposantesInscription()->toArray()) > 0) {
                $faculteEcoleInstitut = array_map(
                    fn ($composanteInscription) => $composanteInscription->getLibelle(),
                    $formation->getComposantesInscription()->toArray()
                );
            }
        }

        $typeF = [];
        $typeF[] = $typeDiplome->getLibelle() ?? '-';

        $lasTypeP = [
            TypeParcoursEnum::TYPE_PARCOURS_LAS1,
            TypeParcoursEnum::TYPE_PARCOURS_LAS23,
            TypeParcoursEnum::TYPE_PARCOURS_LAS123
        ];

        $isDiplomeInge = in_array($typeDiplome->getLibelleCourt() ?? '-', ['DI', 'CMI', 'CPI'], true);

        if ($parcours->getTypeParcours() === TypeParcoursEnum::TYPE_PARCOURS_CPI || $isDiplomeInge) {
            $typeF[] = "Diplôme d’ingénieur / CMI / CPI";
        } elseif (in_array($parcours->getTypeParcours(), $lasTypeP, true)) {
            $typeF[] = 'Licence Accès Santé';
        }

        $data = [
            'description' => "",
            'ects' => $ects,
            'metadata' => [
                'domaine' => $parcours->getFormation()?->getDomaine()?->getLibelle() ?? '-',
                'type-formation' => $typeF,
                'localisation' => $localisationMetadata,
                'faculte-ecole-institut' => $faculteEcoleInstitut,
                'public-concerne' => $parcours->getRegimeInscription(), //Certains sont des tableaux, d'autres en JSON
                'niveau-francais' => $parcours->getNiveauFrancais()?->libelle() ?? '-',
            ],
            'xml-lheo' => $this->generateUrl('app_parcours_export_xml_lheo', ['parcours' => $parcours->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            'fiche-pdf' => $this->generateUrl('app_parcours_export', ['parcours' => $parcours->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            'maquette-pdf' => $this->generateUrl('app_parcours_mccc_export', ['parcours' => $parcours->getId(), '_format' => 'pdf'], UrlGenerator::ABSOLUTE_URL),
            'maquette-json' => $this->generateUrl('app_parcours_export_maquette_json', ['parcours' => $parcours->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
        ];

        return new JsonResponse($data);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{parcours}/versioning/json_data', name: 'app_parcours_versioning_json_data')]
    public function displayParcoursJsonData(Parcours $parcours): Response
    {
        // Définition du serializer
        $classMetadataFactory = new ClassMetadataFactory(new AttributeLoader());
        $serializer = new Serializer(
            [
            new DateTimeNormalizer(),
            new BackedEnumNormalizer(),
            new ObjectNormalizer($classMetadataFactory, propertyTypeExtractor: new ReflectionExtractor()),
        ],
            [new JsonEncoder()]
        );
        try {
            // Création de la réponse JSON au client
            $json = $serializer->serialize($parcours, 'json', [
                AbstractObjectNormalizer::GROUPS => ['parcours_json_versioning'],
                'circular_reference_limit' => 2,
                AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
                AbstractObjectNormalizer::ENABLE_MAX_DEPTH => true,
                DateTimeNormalizer::FORMAT_KEY => 'Y-m-d H:i:s',
            ]);
            return new Response($json, 200, ['Content-Type' => 'application/json']);
        } catch (Exception $e) {
            // Si erreur lors de la serialization
            return new Response(json_encode([
                'error' => 'Une erreur interne est survenue.',
                'message' => "{$e->getMessage()}",
            ]), 422, ['Content-Type' => 'application/json']);
        }
    }

    #[IsGranted('ROLE_SES')]
    #[Route('/{parcours}/versioning/save', name: 'app_parcours_versioning_save')]
    public function saveParcoursIntoJson(
        Parcours               $parcours,
        Filesystem             $fileSystem,
        VersioningParcours $versioningParcours
    ): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $now = new DateTimeImmutable('now');
        $dateHeure = $now->format('d-m-Y_H-i-s');

        try {
            $versioningParcours->saveVersionOfParcours($parcours, $now, true);

            /** @var User $user */
            $user = $this->getUser();
            $successLogTxt = "[{$dateHeure}] Le parcours {$parcours->getId()} a été versionné avec succès. ";
            $successLogTxt .= "Utilisateur : {$user->getPrenom()} {$user->getNom()} ({$user->getUsername()})\n";
            $fileSystem->appendToFile(__DIR__ . "/../../versioning_json/success_log/save_parcours_success.log", $successLogTxt);
            // Message de réussite + redirection
            $this->addFlashBag('success', 'La version du parcours à bien été sauvegardée.');
            if($parcours->isParcoursDefaut() === false) {
                return $this->redirectToRoute('parcours_v2_voir', ['parcours' => $parcours->getId()]);
            }
            return $this->redirectToRoute('formation_v2_voir', ['slug' => $parcours->getFormation()->getSlug()]);
        } catch (Exception $e) {
            // Log error
            $logTxt = "[{$dateHeure}] Le versioning du parcours : {$parcours->getId()} a rencontré une erreur.\n{$e->getMessage()}\n";
            $fileSystem->appendToFile(__DIR__ . "/../../versioning_json/error_log/save_parcours_error.log", $logTxt);

            $this->addFlashBag('error', "Une erreur est survenue lors de la sauvegarde.");
            return $this->redirectToRoute('parcours_v2_voir', ['parcours' => $parcours->getId()]);
        }
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{parcours_versioning}/versioning/view', name: 'app_parcours_versioning_view')]
    public function parcoursVersion(
        ParcoursVersioning $parcours_versioning,
        Filesystem $fileSystem,
        VersioningParcours $versioningParcours,
    ): Response {
        try {
            $loadedVersion = $versioningParcours->loadParcoursFromVersion($parcours_versioning);

            return $this->render('parcours/show_version.html.twig', [
                'parcours' => $loadedVersion['parcours'],
                'formation' => $loadedVersion['parcours']->getFormation(),
                'typeDiplome' => $loadedVersion['parcours']->getTypeDiplome(),
                'typeD' => $this->typeDiplomeResolver->fromTypeDiplome($loadedVersion['parcours']->getTypeDiplome()),
                'dto' => $loadedVersion['dto'],
                'hasParcours' => $loadedVersion['parcours']->getFormation()->isHasParcours(),
                // 'isBut' => $loadedVersion['parcours']->getTypeDiplome()->getLibelleCourt() === 'BUT',
                'dateVersion' => $loadedVersion['dateVersion'],
                'isVersioning' => true,
                'parcoursVersioning' => $parcours_versioning,
                'diffStructureCampagne' => null
            ]);
        } catch (Exception $e) {
            $now = new DateTimeImmutable('now');
            $dateHeure = $now->format('d-m-Y_H-i-s');
            // Log error
            $logTxt = "[{$dateHeure}] La visualisation de la version : {$parcours_versioning->getId()} a rencontré une erreur.\n{$e->getMessage()}\n";
            $fileSystem->appendToFile(__DIR__ . "/../../versioning_json/error_log/view_parcours_error.log", $logTxt);

            $this->addFlashBag('error', "La visualisation de la version a rencontré une erreur.");
            return $this->redirectToRoute('parcours_v2_voir', ['parcours' => $parcours_versioning->getParcours()?->getId()]);
        }
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/check/lheo_invalid_list', name: 'app_parcours_lheo_invalid_list', methods: ['GET'])]
    public function getInvalidXmlLheoList(): Response
    {
        return $this->render('lheo/list.html.twig');
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/check/lheo_invalid_list/contenu', name: 'app_parcours_lheo_invalid_list_content', methods: ['GET'])]
    public function getInvalidXmlLheoListContent(
        Request $request,
        LheoXMLv2 $lheoXML,
        ParcoursRepository $parcoursRepo
    ): Response {
        $errorArray = $this->buildInvalidXmlLheoList($lheoXML, $parcoursRepo);

        if ($request->headers->has('Turbo-Frame')) {
            return $this->render('lheo/_list_content.html.twig', [
                'errorArray' => $errorArray,
            ]);
        }

        return $this->render('lheo/list.html.twig', [
            'errorArray' => $errorArray,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/check/lheo_invalid_export', name: 'app_parcours_lheo_invalid_export')]
    public function exportInvalidXmlLheoList(
        LheoXMLv2 $lheoXML,
        ParcoursRepository $parcoursRepo
    ): Response {
        //todo: a basculer avec HtmlSpreadsheetBundle
        $errorArray = $this->buildInvalidXmlLheoList($lheoXML, $parcoursRepo);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Erreurs LHEO');

        // Headers
        $sheet->setCellValue('A1', 'ID');
        $sheet->setCellValue('B1', 'Type Formation');
        $sheet->setCellValue('C1', 'Formation');
        $sheet->setCellValue('D1', 'Parcours');
        $sheet->setCellValue('E1', 'Etat');
        $sheet->setCellValue('F1', 'Erreurs XML / Validation');

        $sheet->getStyle('A1:F1')->getFont()->setBold(true);
        $sheet->freezePane('A2');

        $row = 2;
        foreach ($errorArray as $e) {
            $sheet->setCellValue('A' . $row, $e['id']);
            $sheet->setCellValue('B' . $row, $e['type_formation_libelle']);
            $sheet->setCellValue('C' . $row, $e['formation_libelle']);
            $sheet->setCellValue('D' . $row, $e['parcours_libelle']);

            $etatLabels = [];
            if (!empty($e['etatParcours'])) {
                foreach (array_keys($e['etatParcours']) as $stateName) {
                    try {
                        $enum = \App\Enums\EtatDpeEnum::tryFrom(strtolower($stateName));
                        if ($enum !== null) {
                            $etatLabels[] = $enum->libelle();
                        } else {
                            $etatLabels[] = $stateName;
                        }
                    } catch (\Exception) {
                        $etatLabels[] = $stateName;
                    }
                }
            }
            if (empty($etatLabels)) {
                $etatLabels[] = 'Initialisé';
            }
            $sheet->setCellValue('E' . $row, implode(', ', $etatLabels));

            // Join errors with a newline character
            $errorsText = implode("\n", $e['xml_errors']);
            $sheet->setCellValue('F' . $row, $errorsText);
            
            // Enable wrap text for errors column
            $sheet->getStyle('F' . $row)->getAlignment()->setWrapText(true);
            $row++;
        }

        // Set dimensions
        $sheet->getColumnDimension('A')->setAutoSize(true);
        $sheet->getColumnDimension('B')->setAutoSize(true);
        $sheet->getColumnDimension('C')->setAutoSize(true);
        $sheet->getColumnDimension('D')->setAutoSize(true);
        $sheet->getColumnDimension('E')->setAutoSize(true);
        $sheet->getColumnDimension('F')->setWidth(100);

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        ob_start();
        $writer->save('php://output');
        $content = ob_get_clean();

        $date = (new \DateTimeImmutable())->format('Y-m-d_His');
        $downloadName = "parcours_invalides_lheo_{$date}.xlsx";

        return new Response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $downloadName . '"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route('/check/lheo_traduction', name: 'app_parcours_lheo_translation_guide', methods: ['GET'])]
    public function lheoTranslationGuide(
        Request             $request,
        LheoErrorTranslator $errorTranslator
    ): Response
    {
        $catalog = $errorTranslator->getCatalog();
        $search = trim((string)$request->query->get('q', ''));
        $selectedCategory = trim((string)$request->query->get('categorie', ''));

        $categories = [];
        foreach ($catalog as $entry) {
            $categories[$entry['category']] = true;
        }
        $categories = array_keys($categories);

        $filteredCatalog = [];
        foreach ($catalog as $tag => $entry) {
            if ($selectedCategory !== '' && $entry['category'] !== $selectedCategory) {
                continue;
            }
            if ($search !== '') {
                $haystack = mb_strtolower($tag . ' ' . $entry['label'] . ' ' . $entry['rule'] . ' ' . $entry['where'] . ' ' . $entry['category']);
                if (!str_contains($haystack, mb_strtolower($search))) {
                    continue;
                }
            }
            $filteredCatalog[$tag] = $entry;
        }

        return $this->render('lheo/translation_guide.html.twig', [
            'catalog' => $filteredCatalog,
            'totalCount' => count($catalog),
            'categories' => $categories,
            'selectedCategory' => $selectedCategory,
            'search' => $search,
        ]);
    }

    /**
     * @return list<array{
     *     id: int|null,
     *     parcours_libelle: string|null,
     *     etatParcours: array<string, mixed>,
     *     formation_libelle: string|null,
     *     type_formation_libelle: string|null,
     *     xml_errors: list<string>,
     *     schema_error_details: list<array{message: string, where: ?string, tag: ?string, raw: string}>,
     *     text_warnings: list<string>
     * }>
     */
    private function buildInvalidXmlLheoList(
        LheoXMLv2          $lheoXML,
        ParcoursRepository $parcoursRepo
    ): array
    {
        $parcoursList = $parcoursRepo->findAllByCampagneCollecte($this->getCampagneCollecte());

        $errorArray = [];
        foreach ($parcoursList as $p) {
            $report = $lheoXML->getValidationReport($p);
            $xmlErrorArray = array_merge($report['schema_errors'], $report['text_warnings']);
            if (!$report['valid'] || count($xmlErrorArray) > 0) {
                $errorArray[] = [
                    'id' => $p->getId(),
                    'parcours_libelle' => $p->getLibelle(),
                    'etatParcours' => GetDpeParcours::getFromParcours($p)?->getEtatValidation() ?? [],
                    'formation_libelle' => $p->getFormation()?->getMention()?->getLibelle(),
                    'type_formation_libelle' => $p->getFormation()?->getTypeDiplome()?->getLibelle(),
                    'xml_errors' => $xmlErrorArray,
                    'schema_error_details' => $report['schema_error_details'],
                    'text_warnings' => $report['text_warnings'],
                ];
            }
        }

        return $errorArray;
    }

    #[IsGranted("ROLE_ADMIN")]
    #[Route('/{idParcours}/mccc/export/pdf', 'app_parcours_valid_mccc_pdf_export')]
    public function getMcccAsPdfForParcours(
        int $idParcours,
        EntityManagerInterface $entityManager
    ) : Response {
        $dpe = $entityManager->getRepository(CampagneCollecte::class)->findOneBy(['defaut' => 1]);
        if ($dpe === null) {
            return new Response(null, 500);
        }
        $annee = $dpe->getAnnee();

        try {
            $file = file_get_contents(__DIR__ . "/../../mccc-export/MCCC-Parcours-{$idParcours}-{$annee}.pdf");
            if($file !== false) {
                return new Response(
                    $file,
                    200,
                    [
                        'Content-Type' => 'application/pdf'
                    ]
                );
            }
        } catch (Exception $error) {
        }

        return new Response(
            json_encode(
                ['error' => "Le parcours n'a pas été trouvé"]
            ) ?: '',
            404,
            [
                'Content-Type' => 'application/json'
            ]
        );
    }

    #[Route('/{parcours}/export-json-urca/cfvu_valid', name: 'app_parcours_export_json_urca_cfvu_valid')]
    public function getJsonExportUrcaCfvuValid(
        Parcours $parcours,
        EntityManagerInterface $entityManager,
        VersioningParcours $versioningParcours
    ): Response {
        //API V1
        $dpeParcours = GetDpeParcours::getFromParcours($parcours);

        if ($dpeParcours !== null && ($dpeParcours->isOffrePubliee() || $dpeParcours->isMaquettesPubliees())) {
            $formation = $parcours->getFormation();
            if ($formation !== null && !$formation->isClassique()) {
                throw $this->createNotFoundException('Formation non classique exclue de l\'API V1.');
            }

            $typeDiplome = $formation?->getTypeDiplome();

            if ($dpeParcours->isMaquettesPubliees()) {
                $currentCfvuVersion = $versioningParcours->getLastCfvuVersion($parcours);
                if ($currentCfvuVersion !== null) {
                    $urlMaquetteJson = $this->generateUrl(
                        'app_parcours_export_maquette_json_validee_cfvu',
                        ['parcours' => $parcours->getId()],
                        UrlGenerator::ABSOLUTE_URL
                    );
                    $urlMaquettePdf = $this->generateUrl(
                        'app_parcours_mccc_export_cfvu_valid',
                        ['parcours' => $parcours->getId(), 'format' => 'simplifie'],
                        UrlGenerator::ABSOLUTE_URL
                    );
                    if (
                        $versioningParcours->versionFilesExist($currentCfvuVersion)
                        && $dpeParcours->getEtatValidationPlace() !== 'valide_sans_cfvu'
                    ) {
                        $versionData = $versioningParcours->loadParcoursFromVersion($currentCfvuVersion);
                        $ects = $versionData['dto']->heuresEctsFormation->sommeFormationEcts ?? 0;
                        $urlFichePdf = $this->generateUrl(
                            'app_parcours_export_pdf_versioning',
                            ['parcours' => $parcours->getId()],
                            UrlGenerator::ABSOLUTE_URL
                        );
                    } else {
                        $ects = $typeDiplome !== null
                            ? ($this->typeDiplomeResolver->fromTypeDiplome($typeDiplome)->calcul($parcours)->heuresEctsFormation->sommeFormationEcts ?? 0)
                            : 0;
                        $urlFichePdf = $this->generateUrl(
                            'app_parcours_export',
                            ['parcours' => $parcours->getId()],
                            UrlGenerator::ABSOLUTE_URL
                        );
                    }
                } else {
                    $urlMaquetteJson = $this->generateUrl(
                        'app_parcours_export_maquette_json',
                        ['parcours' => $parcours->getId()],
                        UrlGenerator::ABSOLUTE_URL
                    );
                    $urlMaquettePdf = $this->generateUrl(
                        'app_parcours_mccc_export',
                        ['parcours' => $parcours->getId(), '_format' => 'pdf'],
                        UrlGenerator::ABSOLUTE_URL
                    );
                    $urlFichePdf = $this->generateUrl(
                        'app_parcours_export',
                        ['parcours' => $parcours->getId()],
                        UrlGenerator::ABSOLUTE_URL
                    );
                    $ects = $typeDiplome !== null
                        ? ($this->typeDiplomeResolver->fromTypeDiplome($typeDiplome)->calcul($parcours)->heuresEctsFormation->sommeFormationEcts ?? 0)
                        : 0;
                }
            } else {
                $urlFichePdf = $this->generateUrl(
                    'app_parcours_export',
                    ['parcours' => $parcours->getId()],
                    UrlGenerator::ABSOLUTE_URL
                );
                $ancestorVersion = $versioningParcours->resolveLastCfvuAncestorVersion($parcours);
                $ancestorParcours = $ancestorVersion?->getParcours();
                if ($ancestorVersion !== null && $ancestorParcours !== null) {
                    $urlMaquetteJson = $this->generateUrl(
                        'app_parcours_export_maquette_json_validee_cfvu',
                        ['parcours' => $ancestorParcours->getId()],
                        UrlGenerator::ABSOLUTE_URL
                    );
                    $urlMaquettePdf = $this->generateUrl(
                        'app_parcours_mccc_export_cfvu_valid',
                        ['parcours' => $ancestorParcours->getId(), 'format' => 'simplifie'],
                        UrlGenerator::ABSOLUTE_URL
                    );
                    if ($versioningParcours->versionFilesExist($ancestorVersion)) {
                        $versionData = $versioningParcours->loadParcoursFromVersion($ancestorVersion);
                        $ects = $versionData['dto']->heuresEctsFormation->sommeFormationEcts ?? 0;
                    } else {
                        $ancestorTd = $ancestorParcours->getFormation()?->getTypeDiplome();
                        $ects = $ancestorTd !== null
                            ? ($this->typeDiplomeResolver->fromTypeDiplome($ancestorTd)->calcul($ancestorParcours)->heuresEctsFormation->sommeFormationEcts ?? 0)
                            : 0;
                    }
                } else {
                    $urlMaquetteJson = $this->generateUrl(
                        'app_parcours_export_maquette_json_minimum',
                        ['parcours' => $parcours->getId()],
                        UrlGenerator::ABSOLUTE_URL
                    );
                    $urlMaquettePdf = '#';
                    $ects = $typeDiplome !== null
                        ? ($this->typeDiplomeResolver->fromTypeDiplome($typeDiplome)->calcul($parcours)->heuresEctsFormation->sommeFormationEcts ?? 0)
                        : 0;
                }
            }

            $localisationMetadata = ['-'];
            $loc = $parcours->getLocalisation();
            if ($loc !== null && $loc->getLibelle() !== null) {
                $localisationMetadata = [$loc->getLibelle()];
            } else {
                $villeArray = $formation?->getLocalisationMention()?->toArray();
                if ($villeArray !== null && count($villeArray) > 0) {
                    $localisationMetadata = array_map(
                        static fn($ville) => $ville->getLibelle(),
                        $villeArray
                    );
                }
            }

            $faculteEcoleInstitut = ['-'];
            $ci = $parcours->getComposanteInscription();
            if ($ci !== null && $ci->getLibelle() !== null) {
                $composanteInscriptionParent = $ci->getComposanteParent();
                $faculteEcoleInstitut = [$composanteInscriptionParent === null ? $ci->getLibelle() : $composanteInscriptionParent->getLibelle()];
            } elseif ($formation !== null && count($formation->getComposantesInscription()->toArray()) > 0) {
                $faculteEcoleInstitut = array_map(
                    static fn($composanteInscription) => $composanteInscription->getLibelle(),
                    $formation->getComposantesInscription()->toArray()
                );
            }

            $typeF = [$typeDiplome?->getLibelle() ?? '-'];
            $typeParcours = $parcours->getTypeParcours();
            $lasTypeP = [
                TypeParcoursEnum::TYPE_PARCOURS_LAS1,
                TypeParcoursEnum::TYPE_PARCOURS_LAS23,
                TypeParcoursEnum::TYPE_PARCOURS_LAS123,
            ];
            $isDiplomeInge = in_array($typeDiplome?->getLibelleCourt() ?? '-', ['DI', 'CMI', 'CPI'], true);
            if ($typeParcours === TypeParcoursEnum::TYPE_PARCOURS_CPI || $isDiplomeInge) {
                $typeF[] = 'Diplôme d’ingénieur / CMI / CPI';
            } elseif (in_array($typeParcours, $lasTypeP, true)) {
                $typeF[] = 'Licence Accès Santé';
            }

            return new JsonResponse([
                'description' => '',
                'ects' => $ects,
                'metadata' => [
                    'domaine' => $formation?->getDomaine()?->getLibelle() ?? '-',
                    'type-formation' => $typeF,
                    'localisation' => $localisationMetadata,
                    'faculte-ecole-institut' => $faculteEcoleInstitut,
                    'public-concerne' => $parcours->getRegimeInscription() ?? [],
                    'niveau-francais' => $parcours->getNiveauFrancais()?->libelle() ?? '-',
                ],
                'xml-lheo' => $this->generateUrl('app_parcours_export_xml_lheo', ['parcours' => $parcours->getId()], UrlGenerator::ABSOLUTE_URL),
                'fiche-pdf' => $urlFichePdf,
                'maquette-pdf' => $urlMaquettePdf,
                'maquette-json' => $urlMaquetteJson,
            ]);
        }

        $parcoursVersion = $entityManager
            ->getRepository(ParcoursVersioning::class)
            ->findLastCfvuVersion($parcours);
        if(count($parcoursVersion) === 0) {
            throw $this->createNotFoundException('Version not found.');
        }

        $parcoursVersion = $parcoursVersion[0];

        $versionData = $versioningParcours->loadParcoursFromVersion($parcoursVersion);
        $parcoursVersionData = $versionData['parcours'];
        $dtoVersionData = $versionData['dto'];


        $typeDiplome = $parcoursVersionData->getFormation()?->getTypeDiplome();
        $ects = $dtoVersionData->heuresEctsFormation->sommeFormationEcts;

        // Gestion de la localisation
        // Vide par défaut : -
        $localisationMetadata = ["-"];
        // Si l'on a une ville sur le parcours
        $loc = $parcoursVersionData->getLocalisation();
        if ($loc !== null && $loc->getLibelle() !== null) {
            $localisationMetadata = [$loc->getLibelle()];
        }
        // Sinon on prend au niveau de la composante
        else {
            $villeArray = $parcoursVersionData->getFormation()?->getLocalisationMention()?->toArray();
            if ($villeArray !== null && count($villeArray) > 0) {
                $localisationMetadata = array_map(
                    fn ($ville) => $ville->getLibelle(),
                    $villeArray
                );
            }
        }

        // Gestion de 'faculte-ecole-institut'
        // ---> Il peut y avoir plusieurs composantes d'inscription au niveau de la formation
        // "-" par défaut
        $faculteEcoleInstitut = ["-"];
        // Si on a au niveau du parcours
        $ci = $parcoursVersionData->getComposanteInscription();
        if ($ci !== null && $ci->getLibelle() !== null) {

            $composanteInscriptionParent = $entityManager->getRepository(Parcours::class)
                ->findOneById($parcoursVersion->getParcours()->getId())
                ?->getComposanteInscription()
                ?->getComposanteParent();

            if ($composanteInscriptionParent === null) {
                $faculteEcoleInstitut = [$ci->getLibelle()];
            } else {
                $faculteEcoleInstitut = [$composanteInscriptionParent->getLibelle()];
            }
        }
        // Sinon, on prend les composantes d'inscription de la formation
        else {
            if(count($parcoursVersionData->getFormation()?->getComposantesInscription()->toArray()) > 0) {
                $faculteEcoleInstitut = array_map(
                    fn ($composanteInscription) => $composanteInscription->getLibelle(),
                    $parcoursVersionData->getFormation()?->getComposantesInscription()->toArray()
                );
            }
        }

        $typeF = [];
        $typeF[] = $typeDiplome?->getLibelle() ?? '-';

        $typeParcours = $entityManager->getRepository(Parcours::class)
            ->findOneById($parcoursVersion->getParcours()->getId())
            ->getTypeParcours();

        $lasTypeP = [
            TypeParcoursEnum::TYPE_PARCOURS_LAS1,
            TypeParcoursEnum::TYPE_PARCOURS_LAS23,
            TypeParcoursEnum::TYPE_PARCOURS_LAS123
        ];

        $isDiplomeInge = in_array($typeDiplome?->getLibelleCourt() ?? '-', ['DI', 'CMI', 'CPI'], true);

        if ($typeParcours === TypeParcoursEnum::TYPE_PARCOURS_CPI || $isDiplomeInge) {
            $typeF[] = "Diplôme d’ingénieur / CMI / CPI";
        } elseif (in_array($typeParcours, $lasTypeP, true)) {
            $typeF[] = 'Licence Accès Santé';
        }

        $data = [
            'description' => "",
            'ects' => $ects ?? 0,
            'metadata' => [
                'domaine' => $parcoursVersionData->getFormation()?->getDomaine()?->getLibelle() ?? '-',
                'type-formation' => $typeF,
                'localisation' => $localisationMetadata,
                'faculte-ecole-institut' => $faculteEcoleInstitut,
                'public-concerne' => $parcoursVersionData->getRegimeInscription() ?? [], //Certains sont des tableaux, d'autres en JSON
                'niveau-francais' => $parcoursVersionData->getNiveauFrancais()?->libelle() ?? '-',
            ],
            'xml-lheo' => $this->generateUrl('app_parcours_export_xml_lheo', ['parcours' => $parcoursVersion->getParcours()->getId()], UrlGenerator::ABSOLUTE_URL),
            'fiche-pdf' => $this->generateUrl('app_parcours_export_pdf_versioning', ['parcours' => $parcours->getId()], UrlGenerator::ABSOLUTE_URL),
            'maquette-pdf' => $this->generateUrl('app_parcours_mccc_export_cfvu_valid', ['parcours' => $parcoursVersion->getParcours()->getId(), 'format' => 'simplifie'], UrlGenerator::ABSOLUTE_URL),
            'maquette-json' => $this->generateUrl('app_parcours_export_maquette_json_validee_cfvu', ['parcours' => $parcoursVersion->getParcours()->getId()], UrlGenerator::ABSOLUTE_URL),
        ]; // //

        return new JsonResponse($data);
    }

    #[Route('/{parcours}/annee-suivante-light/export-json-urca', name: 'app_parcours_export_json_urca_annee_suivante_light')]
    public function getJsonExportUrcaAnneeSuivanteLight(
        Parcours            $parcours,
        EntityManagerInterface $entityManager
    ): Response {
        // Pas de PDF pour N+1
        $urlMaquettePdf = "#";

        // Afficher la maquette de N pour N+1
        // S'il n'y a pas de parcours précédent
        // envoyer un json minimaliste
        $parcoursOrigineVersion = [];
        if($parcours->getParcoursOrigineCopie()){
            $parcoursOrigineVersion = $entityManager->getRepository(ParcoursVersioning::class)
                ->findLastCfvuVersion($parcours->getParcoursOrigineCopie());
        }
        if($parcours->getParcoursOrigineCopie()?->getId() && count($parcoursOrigineVersion) > 0){
            $urlMaquetteJson = $this->generateUrl(
                    'app_parcours_export_maquette_json_validee_cfvu',
                ['parcours' => $parcours->getParcoursOrigineCopie()->getId()],
                    UrlGeneratorInterface::ABSOLUTE_URL
            );
        }
        else {
            $urlMaquetteJson = $this->generateUrl(
                'app_parcours_export_maquette_json_minimum',
                ['parcours' => $parcours->getId()],
                UrlGeneratorInterface::ABSOLUTE_URL
            );
        }

        $typeDiplome = $parcours->getFormation()?->getTypeDiplome();

        if ($typeDiplome === null) {
            throw $this->createNotFoundException('Type de diplôme non trouvé pour le parcours.');
        }

        $typeD = $this->typeDiplomeResolver->fromTypeDiplome($typeDiplome);

        $ects = 0;
        $structure = $typeD->calcul($parcours);
        if (isset($structure->heuresEctsFormation->sommeFormationEcts)) {
            $ects = $structure->heuresEctsFormation->sommeFormationEcts;
        }

        // Gestion de la localisation
        // Vide par défaut : -
        $localisationMetadata = ["-"];
        // Si l'on a une ville sur le parcours
        $loc = $parcours->getLocalisation();
        if ($loc !== null && $loc->getLibelle() !== null) {
            $localisationMetadata = [$loc->getLibelle()];
        }
        // Sinon on prend au niveau de la composante
        else {
            $villes = $parcours->getFormation()->getLocalisationMention();
            if (!$villes->isEmpty()) {
                $localisationMetadata = array_map(
                    fn ($ville) => $ville->getLibelle(),
                    $villes->toArray()
                );
            }
        }

        // Gestion de 'faculte-ecole-institut'
        // ---> Il peut y avoir plusieurs composantes d'inscription au niveau de la formation
        // "-" par défaut
        $faculteEcoleInstitut = ["-"];
        // Si on a au niveau du parcours
        $ci = $parcours->getComposanteInscription();
        if ($ci !== null && $ci->getLibelle() !== null) {
            if ($ci->getComposanteParent() === null) {
                $faculteEcoleInstitut = [$ci->getLibelle()];
            } else {
                $faculteEcoleInstitut = [$ci->getComposanteParent()->getLibelle()];
            }
        }
        // Sinon, on prend les composantes d'inscription de la formation
        else {
            $formation = $parcours->getFormation();
            if ($formation !== null && count($formation->getComposantesInscription()->toArray()) > 0) {
                $faculteEcoleInstitut = array_map(
                    fn ($composanteInscription) => $composanteInscription->getLibelle(),
                    $formation->getComposantesInscription()->toArray()
                );
            }
        }

        $typeF = [];
        $typeF[] = $typeDiplome->getLibelle() ?? '-';

        $lasTypeP = [
            TypeParcoursEnum::TYPE_PARCOURS_LAS1,
            TypeParcoursEnum::TYPE_PARCOURS_LAS23,
            TypeParcoursEnum::TYPE_PARCOURS_LAS123
        ];

        $isDiplomeInge = in_array($typeDiplome->getLibelleCourt() ?? '-', ['DI', 'CMI', 'CPI'], true);

        if ($parcours->getTypeParcours() === TypeParcoursEnum::TYPE_PARCOURS_CPI || $isDiplomeInge) {
            $typeF[] = "Diplôme d’ingénieur / CMI / CPI";
        } elseif (in_array($parcours->getTypeParcours(), $lasTypeP, true)) {
            $typeF[] = 'Licence Accès Santé';
        }

        $data = [
            'description' => "",
            'ects' => $ects,
            'metadata' => [
                'domaine' => $parcours->getFormation()?->getDomaine()?->getLibelle() ?? '-',
                'type-formation' => $typeF,
                'localisation' => $localisationMetadata,
                'faculte-ecole-institut' => $faculteEcoleInstitut,
                'public-concerne' => $parcours->getRegimeInscription(), //Certains sont des tableaux, d'autres en JSON
                'niveau-francais' => $parcours->getNiveauFrancais()?->libelle() ?? '-',
            ],
            'xml-lheo' => $this->generateUrl('app_parcours_export_xml_lheo', ['parcours' => $parcours->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            'fiche-pdf' => $this->generateUrl('app_parcours_export', ['parcours' => $parcours->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            'maquette-pdf' => $urlMaquettePdf,
            'maquette-json' => $urlMaquetteJson,
        ];

        return new JsonResponse($data);
    }

    #[Route('/{id}/upload-logo', name: 'app_parcours_upload_logo', methods: ['POST'])]
    public function uploadLogo(Request $request, Parcours $parcours): JsonResponse
    {
        $this->denyAccessUnlessGranted('EDIT', ['route' => 'app_parcours', 'subject' => $parcours]);

        $files = $request->files->get('logo');

        if (!$files) {
            return new JsonResponse(['success' => false, 'error' => 'Aucun fichier reçu'], 400);
        }

        $hasFormatError = false;
        $hasSizeError = false;

        $url = trim((string)$request->request->get('url'));
        if ($url !== '' && !preg_match('~^https?://~i', $url)) {
            $url = 'https://' . $url;
        }

        foreach ($files as $file) {
            try {
                $uploaded = $this->secureUploadService->upload($file, 'logos');
                $parcours->addLogo($uploaded->getStoredFilename(), $url !== '' ? $url : null);
            } catch (\Exception $e) {
                if (str_contains($e->getMessage(), 'volumineux')) {
                    $hasSizeError = true;
                } else {
                    $hasFormatError = true;
                }
            }
        }

        if ($hasFormatError || $hasSizeError) {
            $errors = [];
            if ($hasSizeError) $errors[] = 'Un ou plusieurs fichier(s) est/sont trop lourd(s) (10 Mo max)';
            if ($hasFormatError) $errors[] = 'Un ou plusieurs fichier(s) n\'est/ne sont pas au bon format (PNG/JPEG/JPG uniquement)';
            return new JsonResponse(['success' => false, 'errors' => $errors], 422);
        }

        $this->entityManager->flush();

        return new JsonResponse(['success' => true]);
    }

    #[Route('/{id}/logos', name: 'app_parcours_logos', methods: ['GET'])]
    public function logos(Parcours $parcours, Request $request): Response
    {
        return $this->render('parcours/_logos.html.twig', [
            'parcours' => $parcours,
            'editable' => $request->query->getBoolean('editable'),
        ]);
    }

    #[Route('/{id}/delete-logo', name: 'app_parcours_delete_logo', methods: ['DELETE'])]
    public function deleteLogo(Request $request, Parcours $parcours): JsonResponse
    {
        $this->denyAccessUnlessGranted('EDIT', ['route' => 'app_parcours', 'subject' => $parcours]);

        $data = json_decode($request->getContent(), true) ?? $request->request->all();
        $filename = $data['filename'] ?? null;

        if (!$filename) {
            return new JsonResponse(['success' => false, 'error' => 'Nom de fichier manquant'], 400);
        }

        $parcours->removeLogo((string)$filename);
        $this->entityManager->flush();

        $this->secureUploadService->delete('logos', (string)$filename);

        return new JsonResponse(['success' => true]);
    }


    // Route directe vers un logo pour alimenter l'API - logos du Parcours
    #[Route('/{id}/logo/{filename}/export-json-urca', name: 'app_parcours_logo', methods: ['GET'])]
    public function logo(Parcours $parcours, string $filename): Response
    {
        $filePath = $this->secureUploadService->resolveStoredFilePath('logos', $filename);

        if (!file_exists($filePath)) {
            throw $this->createNotFoundException();
        }

        return new BinaryFileResponse($filePath);
    }

    // Route directe pour alimenter l'API - logos du TypeDiplome
    #[Route('/type_diplome/{td}/logo/{filename}/export-json-urca', name: 'app_parcours_type_diplome_logos')]
    public function typeDiplomeLogos(TypeDiplome $td, string $filename): Response {
        $filePath = $this->secureUploadService->resolveStoredFilePath('logos', $filename);

        if(!file_exists($filePath)) {
            throw $this->createNotFoundException();
        }

        return new BinaryFileResponse($filePath);
    }

    #[Route('/{parcours}/v2/export-xml-lheo', name: 'app_parcours_export_xml_lheo_v2')]
    public function getXmlLheoV2(Parcours $parcours, LheoXMLv2 $lheoV2) : Response {
        $xml = $lheoV2->generateLheoXMLFromParcours($parcours, true);
        // Validation
        libxml_use_internal_errors(true);
        $isValid = $lheoV2->validateLheoSchema($xml);
        $xml_errors = [];
        if (!$isValid) {
            foreach (libxml_get_errors() as $error) {
                $xml_errors[] = $lheoV2->decodeErrorMessages($error->message);
            }
        }
        libxml_clear_errors();
        // Si le XML généré est valide, on le renvoie
        if ($isValid) {
            return new Response($xml, 200, ['Content-Type' => 'application/xml']);
        } // Sinon, on avertit le client
        else {
            return $this->render('lheo/error.html.twig', [
                'errors' => $xml_errors
            ]);
        }   
    }
}
