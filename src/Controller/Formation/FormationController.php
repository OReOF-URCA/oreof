<?php
/*
 * Copyright (c) 2026. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Controller/Parcours/ParcoursV2Controller.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 16/01/2026 22:28
 */

namespace App\Controller\Formation;

use App\Classes\GetDpeParcours;
use App\Controller\BaseController;
use App\Entity\Formation;
use App\Entity\Parcours;
use App\Enums\EtatChangeRfEnum;
use App\Enums\TypeRfEnum;
use App\Form\FormationStep1Type;
use App\Form\FormationStep2Type;
use App\Form\FormationStep3Type;
use App\Navigation\Breadcrumb\Attribute\Breadcrumb;
use App\Navigation\Breadcrumb\Breadcrumb as BreadcrumbService;
use App\Repository\ChangeRfRepository;
use App\Repository\FormationTabStateRepository;
use App\Repository\ParcoursTabStateRepository;
use App\Service\DeleteExceptionFormatter;
use App\Service\Formation\FormationDeleteService;
use App\Service\LheoXML;
use App\Service\VersioningFormation;
use App\Service\VersioningParcours;
use App\TypeDiplome\TypeDiplomeResolver;
use App\Utils\TurboStreamResponseFactory;
use Jfcherng\Diff\DiffHelper;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\WorkflowInterface;
use App\Utils\Access;
use Throwable;

#[Route('/formation/v2', name: 'formation_v2_')]
class FormationController extends BaseController
{
    #[Route('/{slug}/modifier', name: 'modifier')]
    #[Breadcrumb(menuKey: 'offre.detail_mentions')]
    public function modifier(
        Request                     $request,
        ParcoursTabStateRepository $parcoursTabStateRepository,
        FormationTabStateRepository $statesRepo,
        TypeDiplomeResolver         $typeDiplomeResolver,
        BreadcrumbService           $breadcrumb,
        ChangeRfRepository $changeRfRepository,
        #[Target('changeRf')]
        WorkflowInterface  $changeRfWorkflow,
        #[MapEntity(mapping: ['slug' => 'slug'])]
        Formation                   $formation
    ): Response
    {
        $firstParcoursGarde = $formation->isHasParcours() === false ? ($formation->getParcours()->first() ?: null) : null;
        $verrouilleParWorkflow = $firstParcoursGarde instanceof Parcours
            && !Access::isEditable($firstParcoursGarde);
        
        $canEditGenerique = $this->isGranted('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION') && $formation->isClassique() === false;

        if ($verrouilleParWorkflow || (!$this->isGranted('EDIT', $formation) && !$canEditGenerique)) {
            $this->addFlash('danger', 'La formation est verrouillée ou vous n\'avez pas les droits de modification.');

            $url = $this->generateUrl('formation_v2_voir', ['slug' => $formation->getSlug()]);
            $response = $this->redirect($url);
            $response->headers->set('Turbo-Location', $url);

            return $response;
        }


        $breadcrumb->add(
            $formation->getDisplay() ?: ($formation->getDisplayLong() ?: 'Formation'),
            'formation_v2_voir',
            ['slug' => $formation->getSlug()]
        );
        $breadcrumb->add('Modifier la formation');

        $tabStates = $statesRepo->indexByTabKey($formation);

        $firstParcours = $formation->getParcours()->first() ?: null;
        $parcours = $firstParcours instanceof Parcours ? $firstParcours : null;
        $demandesChangeRfEnCours = $this->getDemandesChangeRfEnCours($formation, $changeRfRepository, $changeRfWorkflow);

        $parameters = [
            'tab' => 'localisation',
            'formation' => $formation,
            'parcours' => $parcours,
            'typeDiplome' => $formation->getTypeDiplome(),
            'form' => $this->createForm(FormationStep1Type::class, $formation),
            'titre' => 'Localisation et organisation de la formation',
            'texte_help' => 'Indiquez les éléments de localisation et d\'organisation de la formation',
            'tabStates' => $tabStates,
            'demandesChangeRfEnCours' => $demandesChangeRfEnCours,
        ];

        if ($formation->hasParcours() === false && $parcours !== null) {
            //pas de parcours, donc on calcule les données du parcours par défaut
            $tabStatesParcours = $parcoursTabStateRepository->indexByTabKey($parcours);
            $typeD = $typeDiplomeResolver->fromParcours($parcours);
            $dto = $typeD->calcul($parcours);

            $parameters['tabStatesParcours'] = $tabStatesParcours;
            $parameters['dto'] = $dto;
        }

        // Si Turbo charge un frame, ne calcule pas la structure complète
        if ($request->headers->has('Turbo-Frame')) {
            return $this->render('formation_v2/tabs/_localisation.html.twig', [
                'formation' => $formation,
                'parcours' => $parcours,
                'form' => $parameters['form']->createView(),
                'titre' => $parameters['titre'],
                'texte_help' => $parameters['texte_help'],
                'tabStates' => $tabStates,
                'demandesChangeRfEnCours' => $demandesChangeRfEnCours,
            ]);
        }

        return $this->render('formation_v2/modifier.html.twig', array_merge($parameters, [
        ]));
    }

    #[Route('/{slug}', name: 'voir', methods: ['GET'])]
    #[Breadcrumb(menuKey: 'offre.detail_mentions')]
    public function show(
        Request             $request,
        #[MapEntity(mapping: ['slug' => 'slug'])]
        Formation           $formation,
        LheoXML             $lheoXML,
        VersioningParcours  $versioningParcours,
        VersioningFormation $versioningFormation,
        BreadcrumbService   $breadcrumb,
    ): Response
    {
        $canAccess = false;
        if($this->isGranted('SHOW', $formation) 
            || (!$formation->isClassique() && $this->isGranted('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION'))
        ) {
            $canAccess = true;
        }
        if (!$canAccess) {
            throw $this->createAccessDeniedException('Vous n\'avez pas accès à cette formation.');
        }

        $breadcrumb->add(
            $formation->getDisplay() ?: ($formation->getDisplayLong() ?: 'Formation')
        );

        $typeDiplome = $formation->getTypeDiplome();
        if ($typeDiplome === null) {
            throw $this->createNotFoundException();
        }

        $typeD = $this->typeDiplomeResolver->fromTypeDiplome($typeDiplome);

        $firstParcours = $formation->getParcours()->first() ?: null;
        $parcours = $firstParcours instanceof Parcours ? $firstParcours : null;
        $dpeParcours = $parcours !== null ? GetDpeParcours::getFromParcours($parcours) : null;

        $hasLastVersion = false;
        $cssDiff = DiffHelper::getStyleSheet();
        $textDifferencesParcours = [];
        $textDifferencesParcoursCampagne = [];

        if ($formation->isHasParcours() === false && $parcours !== null) {
            $textDifferencesParcours = $versioningParcours->getDifferencesBetweenParcoursAndLastVersion($parcours);
            $textDifferencesParcoursCampagne = $versioningParcours->getDifferencesBetweenParcoursAndLastVersion($parcours, true);
            $hasLastVersion = $versioningParcours->hasLastVersion($parcours);
        } else {
            $hasLastVersion = $versioningFormation->hasLastVersion($formation);
        }

        $formationStringDifferences = $versioningFormation->getDifferencesBetweenFormationAndLastVersion($formation);
        $formationCampagneStringDifferences = $versioningFormation->getDifferencesBetweenFormationAndLastVersion($formation, true);

        $diffCountLastVersion = 0;
        foreach (array_merge($formationStringDifferences, $textDifferencesParcours) as $fieldDiff) {
            if (is_string($fieldDiff) && trim(strip_tags($fieldDiff)) !== '') {
                $diffCountLastVersion++;
            }
        }

        $diffCountCampagne = 0;
        foreach (array_merge($formationCampagneStringDifferences, $textDifferencesParcoursCampagne) as $fieldDiff) {
            if (is_string($fieldDiff) && trim(strip_tags($fieldDiff)) !== '') {
                $diffCountCampagne++;
            }
        }

        $canSeeDifferences = $this->isGranted('RELATED_TO_PARCOURS', $formation);
        $displayComparaison = $request->query->get('optionDisplay', 'false');

        return $this->render('formation_v2/voir.html.twig', [
            'formation' => $formation,
            'parcours' => $parcours,
            'dpeParcours' => $dpeParcours,
            'typeDiplome' => $typeDiplome,
            'hasParcours' => $formation->isHasParcours(),
            'typeD' => $typeD,
            'lheoXML' => $lheoXML,
            'cssDiff' => $cssDiff,
            'stringDifferencesParcoursDefaut' => $textDifferencesParcours,
            'stringDifferencesParcoursDefautCampagne' => $textDifferencesParcoursCampagne,
            'stringDifferencesFormation' => $formationStringDifferences,
            'stringDifferencesFormationCampagne' => $formationCampagneStringDifferences,
            'diffCountLastVersion' => $diffCountLastVersion,
            'diffCountCampagne' => $diffCountCampagne,
            'versioningParcours' => $versioningParcours,
            'hasLastVersion' => $hasLastVersion,
            'displayComparaison' => $displayComparaison,
            'canSeeDifferences' => $canSeeDifferences,
        ]);
    }

    // #[Route('/{parcours}/modifier/annee/{annee}', name: 'annee')]
    // #[Breadcrumb(menuKey: 'offre.detail_mentions')]
    // public function annee(
    //     Parcours          $parcours,
    //     Annee             $annee,
    //     BreadcrumbService $breadcrumb
    // ): Response
    // {
    //     if ($parcours->getFormation() !== null) {
    //         $breadcrumb->add(
    //             $parcours->getFormation()->getDisplay(),
    //             'formation_v2_voir',
    //             ['slug' => $parcours->getFormation()->getSlug()]
    //         );
    //     }
    //     $breadcrumb->add(
    //         $parcours->getDisplay(),
    //         'formation_v2_modifier',
    //         ['slug' => $parcours->getFormation()?->getSlug()]
    //     );
    //     $breadcrumb->add('Année ' . $annee->getOrdre());

    //     return $this->render('parcours_v2/tabs/_annee.html.twig', [
    //         'annee' => $annee,
    //         'parcours' => $parcours
    //     ]);
    // }

    // #[Route('/{parcours}/modifier/semestre/{semestreParcours}', name: 'semestre')]
    // #[Breadcrumb(menuKey: 'offre.detail_mentions')]
    // public function semestre(
    //     ValidationIssueRepository   $validationIssueRepository,
    //     Request                     $request,
    //     TypeDiplomeResolver         $typeDiplomeResolver,
    //     Parcours                    $parcours,
    //     SemestreParcours            $semestreParcours,
    //     SemesterValidationRefresher $refresher,
    //     BreadcrumbService           $breadcrumb,
    // ): Response
    // {
    //     if ($parcours->getFormation() !== null) {
    //         $breadcrumb->add(
    //             $parcours->getFormation()->getDisplay(),
    //             'formation_v2_voir',
    //             ['slug' => $parcours->getFormation()->getSlug()]
    //         );
    //     }
    //     $breadcrumb->add(
    //         $parcours->getDisplay(),
    //         'formation_v2_modifier',
    //         ['slug' => $parcours->getFormation()?->getSlug()]
    //     );
    //     $breadcrumb->add('Semestre ' . $semestreParcours->getOrdre());

    //     // refresh du semestre si dirty
    //     $refresher->refreshIfDirty($semestreParcours, $parcours);

    //     $typeD = $typeDiplomeResolver->fromParcours($parcours);
    //     $dtoSemestre = $typeD->calculStructureSemestre($semestreParcours, $parcours);

    //     $parameters = [
    //         'semestreParcours' => $semestreParcours,
    //         'semestre' => $dtoSemestre,
    //         'parcours' => $parcours,
    //         'validationsIssues' => $validationIssueRepository->findBySemestre($dtoSemestre->semestre->getId())
    //     ];

    //     // Si la requête vient d'un Turbo Frame (header `Turbo-Frame` présent), renvoyer uniquement le fragment
    //     if ($request->headers->has('Turbo-Frame')) {
    //         return $this->render('parcours_v2/tabs/_semestre.html.twig', $parameters);
    //     }

    //     $dto = $typeD->calcul($parcours);

    //     // Sinon renvoyer la page complète (index) qui inclura le fragment dans son corps
    //     return $this->render('parcours_v2/modifier.html.twig', array_merge($parameters, [
    //         'tab' => 'semestre',
    //         'dpeParcours' => GetDpeParcours::getFromParcours($parcours),
    //         'dto' => $dto
    //     ]));
    // }

    // #[Route('/{parcours}/modifier/semestre/{semestreParcours}/validation', name: 'semestre_validation')]
    // public function semestreValidation(
    //     Request                     $request,
    //     TypeDiplomeResolver         $typeDiplomeResolver,
    //     Parcours                    $parcours,
    //     SemestreParcours            $semestreParcours,
    //     SemesterValidationRefresher $refresher
    // ): Response
    // {
    //     // refresh du semestre si dirty
    //     $refresher->forceRefresh($semestreParcours, $parcours);

    //     $typeD = $typeDiplomeResolver->fromParcours($parcours);
    //     $dtoSemestre = $typeD->calculStructureSemestre($semestreParcours, $parcours);

    //     $parameters = [
    //         'semestreParcours' => $semestreParcours,
    //         'semestre' => $dtoSemestre,
    //         'parcours' => $parcours
    //     ];

    //     return $this->render('parcours_v2/tabs/_semestre.html.twig', $parameters);
    // }

    #[Route('/{formation}/modifier/tabs/{tab}', name: 'tabs')]
    #[Breadcrumb(menuKey: 'offre.detail_mentions')]
    public function tabs(
        TypeDiplomeResolver         $typeDiplomeResolver,
        FormationTabStateRepository $statesRepo,
        ParcoursTabStateRepository  $parcoursTabStateRepository,
        ChangeRfRepository $changeRfRepository,
        #[Target('changeRf')]
        WorkflowInterface  $changeRfWorkflow,
        Formation                   $formation,
        string                      $tab,
        Request                     $request,
        BreadcrumbService           $breadcrumb,
    ): Response
    {
        $canEditGenerique = $this->isGranted('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION') && $formation->isClassique() === false;
        if (!$this->isGranted('EDIT', $formation) && !$canEditGenerique) {
            $this->addFlash('danger', 'La formation est verrouillée ou vous n\'avez pas les droits de modification.');

            $url = $this->generateUrl('formation_v2_voir', ['slug' => $formation->getSlug()]);
            $response = $this->redirect($url);
            $response->headers->set('Turbo-Location', $url);

            return $response;
        }

        $breadcrumb->add(
            $formation->getDisplay() ?: ($formation->getDisplayLong() ?: 'Formation'),
            'formation_v2_voir',
            ['slug' => $formation->getSlug()]
        );
        $breadcrumb->add('Modifier la formation');

        $form = null;
        $tabView = $tab;
        $titre = null;
        $texte_help = null;
        $extraParams = [];

        switch ($tab) {
            case 'localisation':
                $form = $this->createForm(FormationStep1Type::class, $formation);
                $titre = 'Localisation et organisation de la formation';
                $texte_help = 'Indiquez les éléments de localisation et d\'organisation de la formation';
                $extraParams['demandesChangeRfEnCours'] = $this->getDemandesChangeRfEnCours(
                    $formation,
                    $changeRfRepository,
                    $changeRfWorkflow,
                );
                break;
            case 'presentation':
                $form = $this->createForm(FormationStep2Type::class, $formation);
                $titre = 'Présentation de la formation';
                $texte_help = 'Indiquez les éléments descriptifs de la formation';
                break;
            case 'structure':
                $titre = 'Structure de la formation';
                $texte_help = 'Indiquez les éléments structurant de la formation';
                $form = $this->createForm(FormationStep3Type::class, $formation);
                break;
            default:
                throw $this->createNotFoundException('Onglet de formation inconnu');
        }

        $tabStates = $statesRepo->indexByTabKey($formation);

        $firstParcours = $formation->getParcours()->first() ?: null;
        $parcours = $firstParcours instanceof Parcours ? $firstParcours : null;

        $parameters = array_merge([
            'formation' => $formation,
            'parcours' => $parcours,
            'form' => $form->createView(),
            'titre' => $titre,
            'texte_help' => $texte_help,
            'tabStates' => $tabStates,
            'typeDiplome' => $formation->getTypeDiplome(),
        ], $extraParams);

        if ($formation->hasParcours() === false && $parcours !== null) {
            $tabStatesParcours = $parcoursTabStateRepository->indexByTabKey($parcours);
            $typeD = $typeDiplomeResolver->fromParcours($parcours);
            $dto = $typeD->calcul($parcours);

            $parameters['tabStatesParcours'] = $tabStatesParcours;
            $parameters['dto'] = $dto;
        }

        // Si la requête vient d'un Turbo Frame (header `Turbo-Frame` présent), renvoyer uniquement le fragment
        if ($request->headers->has('Turbo-Frame')) {
            return $this->render('formation_v2/tabs/_' . $tabView . '.html.twig', $parameters);
        }

        // Sinon renvoyer la page complète (index) qui inclura le fragment dans son corps
        return $this->render('formation_v2/modifier.html.twig', array_merge($parameters, [
            'tab' => $tabView
        ]));
    }

    /**
     * @return array{rf: list<array{demande: \App\Entity\ChangeRf, place: string, etatLabel: string}>, corf: list<array{demande: \App\Entity\ChangeRf, place: string, etatLabel: string}>}
     */
    private function getDemandesChangeRfEnCours(
        Formation          $formation,
        ChangeRfRepository $changeRfRepository,
        WorkflowInterface  $changeRfWorkflow,
    ): array
    {
        $result = ['rf' => [], 'corf' => []];

        foreach ($changeRfRepository->findBy(['formation' => $formation], ['dateDemande' => 'DESC']) as $demande) {
            $marking = $changeRfWorkflow->getMarking($demande);
            if ($marking->has('effectuee')) {
                continue;
            }

            $place = (string)(array_key_first($marking->getPlaces()) ?? 'soumis_conseil');
            $entry = [
                'demande' => $demande,
                'place' => $place,
                'etatLabel' => EtatChangeRfEnum::tryFrom($place)?->libelle() ?? $place,
            ];

            if ($demande->getTypeRf() === TypeRfEnum::CORF) {
                $result['corf'][] = $entry;
            } else {
                $result['rf'][] = $entry;
            }
        }

        return $result;
    }

    #[Route('/{formation}/supprimer', name: 'supprimer', methods: ['GET'])]
    public function supprimer(
        Formation $formation,
        Request $request,
        FormationDeleteService $deleteService,
        BreadcrumbService $breadcrumb,
        TurboStreamResponseFactory $turboStream,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $breadcrumb->add(
            $formation->getDisplay() ?: ($formation->getDisplayLong() ?: 'Formation'),
            'formation_v2_voir',
            ['slug' => $formation->getSlug()]
        );
        $breadcrumb->add('Suppression définitive');

        $analysis = $deleteService->analyze($formation);

        $isTurbo = $request->getPreferredFormat() === 'turbo-stream'
            || str_contains((string) $request->headers->get('Accept', ''), 'text/vnd.turbo-stream.html')
            || $request->isXmlHttpRequest();

        if ($isTurbo) {
            return $turboStream->streamOpenModalFromTemplates(
                'Supprimer définitivement la formation',
                $formation->getDisplayLong(),
                'formation_v2/_modal_delete.html.twig',
                [
                    'formation' => $formation,
                    'analysis' => $analysis,
                ],
                'formation_v2/_modal_delete_footer.html.twig',
                [
                    'formation' => $formation,
                    'analysis' => $analysis,
                ]
            );
        }

        return $this->render('formation_v2/supprimer.html.twig', [
            'formation' => $formation,
            'analysis' => $analysis,
        ]);
    }

    #[Route('/{formation}/supprimer', name: 'supprimer_post', methods: ['POST'])]
    public function supprimerPost(
        Formation $formation,
        Request $request,
        FormationDeleteService $deleteService,
        TurboStreamResponseFactory $turboStream,
        LoggerInterface $logger,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $isTurbo = $request->getPreferredFormat() === 'turbo-stream'
            || str_contains((string) $request->headers->get('Accept', ''), 'text/vnd.turbo-stream.html')
            || $request->isXmlHttpRequest();

        $csrfToken = (string) $request->request->get('_token', $request->request->get('csrf_token', ''));
        if (!$this->isCsrfTokenValid('formation_delete_' . $formation->getId(), $csrfToken)) {
            if ($isTurbo) {
                return $turboStream->streamToastError('Token CSRF invalide ou expiré.');
            }
            $this->addFlash('danger', 'Token CSRF invalide ou expiré.');

            return $this->redirectToRoute('formation_v2_supprimer', ['formation' => $formation->getId()]);
        }

        $analysis = $deleteService->analyze($formation);
        if (!$analysis->canDelete()) {
            $msg = implode(' ', $analysis->blockingReasons);
            if ($isTurbo) {
                return $turboStream->streamToastError($msg);
            }
            $this->addFlash('danger', $msg);

            return $this->redirectToRoute('formation_v2_supprimer', ['formation' => $formation->getId()]);
        }

        $confirmationText = trim((string) $request->request->get('confirmation_text', ''));
        $expectedTexts = array_filter([
            trim($formation->getDisplayLong()),
            trim((string) $formation->getDisplay()),
            trim((string) $formation->getMention()?->getLibelle()),
            trim((string) $formation->getSigle()),
        ]);

        $matches = mb_strtoupper($confirmationText) === 'SUPPRIMER';
        if (!$matches) {
            foreach ($expectedTexts as $exp) {
                if (mb_strtoupper($confirmationText) === mb_strtoupper($exp)) {
                    $matches = true;
                    break;
                }
            }
        }

        if (!$matches) {
            $msg = sprintf(
                'Le texte saisi (« %s ») ne correspond pas au libellé de la formation (« %s ») ou à « SUPPRIMER ». La suppression a été annulée.',
                $confirmationText,
                $formation->getDisplay()
            );
            if ($isTurbo) {
                return $turboStream->streamToastError($msg);
            }
            $this->addFlash('danger', $msg);

            return $this->redirectToRoute('formation_v2_supprimer', ['formation' => $formation->getId()]);
        }

        $force = (bool) $request->request->get('force', false);
        if ($analysis->hasSharedDependencies() && !$force) {
            $msg = 'Des dépendances partagées ont été détectées. Vous devez cocher la confirmation explicite de forçage pour supprimer cette formation.';
            if ($isTurbo) {
                return $turboStream->streamToastError($msg);
            }
            $this->addFlash('danger', $msg);

            return $this->redirectToRoute('formation_v2_supprimer', ['formation' => $formation->getId()]);
        }

        $libelle = $formation->getDisplay();
        $formationId = $formation->getId();

        try {
            $deleteService->delete($formation, $force);
        } catch (Throwable $e) {
            $logger->error(
                'Échec de la suppression de la formation ID {id} ({libelle}) : {error}',
                [
                    'id' => $formationId,
                    'libelle' => $libelle,
                    'error' => $e->getMessage(),
                    'exception' => $e,
                ]
            );
            $errorMsg = DeleteExceptionFormatter::format($libelle ?: ('Formation #' . $formationId), $e);
            if ($isTurbo) {
                return $turboStream->streamToastError($errorMsg);
            }
            $this->addFlash('danger', $errorMsg);

            return $this->redirectToRoute('formation_v2_supprimer', ['formation' => $formationId]);
        }

        $flashMsg = sprintf('La formation « %s » a été définitivement supprimée.', $libelle);
        $this->addFlash('success', $flashMsg);

        $referer = (string) $request->headers->get('referer', '');
        if (str_contains($referer, '/offre/')) {
            $redirectUrl = $this->generateUrl('offre_v2_index');
        } elseif (str_contains($referer, '/structure/')) {
            $redirectUrl = $this->generateUrl('structure_formation_index');
        } else {
            $redirectUrl = $this->generateUrl('app_formation_index');
        }

        if ($isTurbo) {
            return $turboStream->stream('formation_v2/turbo/delete_success.stream.html.twig', [
                'redirectUrl' => $redirectUrl,
                'formationId' => $formationId,
                'toastMessage' => $flashMsg,
            ]);
        }

        return $this->redirect($redirectUrl);
    }
}
