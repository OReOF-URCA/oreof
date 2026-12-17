<?php
/*
 * Copyright (c) 2026. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Controller/Parcours/ParcoursV2Controller.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 16/01/2026 22:28
 */

namespace App\Controller\Parcours;

use App\Classes\GetDpeParcours;
use App\Controller\BaseController;
use App\Entity\Annee;
use App\Entity\Parcours;
use App\Entity\SemestreParcours;
use App\DTO\ParcoursDuplicationConfig;
use App\DTO\TranslatableKey;
use App\Enums\ValidationStatusEnum;
use App\Form\ParcoursDuplicationType;
use App\Form\ParcoursStep1Type;
use App\Form\ParcoursStep2Type;
use App\Form\ParcoursStep3Type;
use App\Form\ParcoursStep5Type;
use App\Form\ParcoursStep6Type;
use App\Form\ParcoursStep7Type;
use App\Navigation\Breadcrumb\Attribute\Breadcrumb;
use App\Navigation\Breadcrumb\Breadcrumb as BreadcrumbService;
use App\Repository\ParcoursTabStateRepository;
use App\Repository\ValidationIssueRepository;
use App\Service\DeleteExceptionFormatter;
use App\Service\LheoXMLv2;
use App\Service\Parcours\ParcoursAccessExplainer;
use App\Service\Parcours\ParcoursDeleteService;
use App\Service\Parcours\ParcoursDuplicationService;
use App\Service\SecureUploadService;
use App\Service\Validation\SemesterValidationRefresher;
use App\Service\VersioningFormation;
use App\Service\VersioningParcours;
use App\TypeDiplome\TypeDiplomeResolver;
use App\Utils\Access;
use App\Utils\TurboStreamResponseFactory;
use Doctrine\ORM\EntityManagerInterface;
use Jfcherng\Diff\DiffHelper;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

#[Route('/parcours/v2', name: 'parcours_v2_')]
class ParcoursController extends BaseController
{
    #[Route('/{parcours}/modifier', name: 'modifier')]
    #[Breadcrumb(menuKey: 'offre.detail_mentions')]
    public function modifier(
        Request                    $request,
        ParcoursTabStateRepository $statesRepo,
        TypeDiplomeResolver        $typeDiplomeResolver,
        BreadcrumbService          $breadcrumb,
        ParcoursAccessExplainer    $accessExplainer,
        Parcours                   $parcours
    ): Response
    {
        $canAccess = false;
        if($this->isGranted('EDIT', $parcours) 
            || (!$parcours->getFormation()->isClassique() && $this->isGranted('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION'))
        ) {
            $canAccess = true;
        }

        if (!$canAccess) {
            $reason = $accessExplainer->explainEditDenial($parcours);
            $this->addFlash('danger', $reason);

            $url = $this->generateUrl('parcours_v2_voir', ['parcours' => $parcours->getId()]);
            $response = $this->redirect($url);
            $response->headers->set('Turbo-Location', $url);

            return $response;
        }

        if ($parcours->getFormation() !== null) {
            $breadcrumb->add(
                $parcours->getFormation()->getDisplay(),
                'formation_v2_voir',
                ['slug' => $parcours->getFormation()->getSlug()]
            );
        }
        $breadcrumb->add(
            $parcours->getDisplay(),
            'parcours_v2_voir',
            ['parcours' => $parcours->getId()]
        );
        $breadcrumb->add('Modifier le parcours');

        $tabStates = $statesRepo->indexByTabKey($parcours);
        $dpeParcours = GetDpeParcours::getFromParcours($parcours);
        $canEditTab = Access::isTabEditable($dpeParcours, 'presentation');
        $form = $canEditTab ? $this->createForm(ParcoursStep1Type::class, $parcours) : null;

        $parameters = [
            'tab' => 'presentation',
            'parcours' => $parcours,
            'form' => $form?->createView(),
            'titre' => 'Présentation du parcours',
            'texte_help' => 'Indiquez les éléments du parcours',
            'dpeParcours' => $dpeParcours,
            'canEditTab' => $canEditTab,
            'tabStates' => $tabStates,
            'typeDiplome' => $parcours->getFormation()?->getTypeDiplome(),
        ];

        // Si Turbo charge un frame, ne calcule pas la structure complète
        if ($request->headers->has('Turbo-Frame')) {
            return $this->render('parcours_v2/tabs/_presentation.html.twig', $parameters);
        }

        $typeD = $typeDiplomeResolver->fromParcours($parcours);
        $dto = $typeD->calcul($parcours);

        return $this->render('parcours_v2/modifier.html.twig', array_merge($parameters, [
            'typeD' => $typeD,
            'isCompetencesImposees' => $typeD->hasReferentielCompetencesImpose($parcours),
            'dto' => $dto,
        ]));
    }

    #[Route('/{parcours}', name: 'voir', methods: ['GET'])]
    #[Breadcrumb(menuKey: 'offre.detail_mentions')]
    public function voir(
        Request                $request,
        Parcours               $parcours,
        VersioningParcours     $versioningParcours,
        VersioningFormation    $versioningFormation,
        BreadcrumbService      $breadcrumb,
    ): Response
    {
        $canAccess = false;
        if ($this->isGranted('SHOW', $parcours) 
            || (!$parcours->getFormation()->isClassique() && $this->isGranted('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION'))
        ) {
            $canAccess = true;
        }
        if(!$canAccess){
            throw $this->createAccessDeniedException('Vous n\'avez pas accès à ce parcours.');
        }
            
        $formation = $parcours->getFormation();
        if ($formation === null) {
            throw $this->createNotFoundException();
        }
        $typeDiplome = $formation->getTypeDiplome();
        if ($typeDiplome === null) {
            throw $this->createNotFoundException();
        }

        $breadcrumb->add(
            $formation->getDisplay(),
            'formation_v2_voir',
            ['slug' => $formation->getSlug()]
        );
        $breadcrumb->add(
            $parcours->getDisplay()
        );

        $typeD = $this->typeDiplomeResolver->fromTypeDiplome($typeDiplome);

        $cssDiff = DiffHelper::getStyleSheet();
        $textDifferencesParcours = $versioningParcours->getDifferencesBetweenParcoursAndLastVersion($parcours);
        $textDifferencesParcoursCampagne = $versioningParcours->getDifferencesBetweenParcoursAndLastVersion($parcours, true);
        $textDifferencesFormation = $versioningFormation->getDifferencesBetweenFormationAndLastVersion($formation);
        $textDifferencesFormationCampagne = $versioningFormation->getDifferencesBetweenFormationAndLastVersion($formation, true);
        $hasLastVersion = $versioningParcours->hasLastVersion($parcours);

        $diffCountLastVersion = 0;
        foreach (array_merge($textDifferencesFormation, $textDifferencesParcours) as $fieldDiff) {
            if (is_string($fieldDiff) && trim(strip_tags($fieldDiff)) !== '') {
                $diffCountLastVersion++;
            }
        }

        $diffCountCampagne = 0;
        foreach (array_merge($textDifferencesFormationCampagne, $textDifferencesParcoursCampagne) as $fieldDiff) {
            if (is_string($fieldDiff) && trim(strip_tags($fieldDiff)) !== '') {
                $diffCountCampagne++;
            }
        }

        $canSeeDifferences = $this->isGranted('RELATED_TO_PARCOURS', $parcours);
        $displayComparaison = $request->query->get('optionDisplay', 'false');
        $dpeParcours = GetDpeParcours::getFromParcours($parcours);

        return $this->render('parcours_v2/voir.html.twig', [
            'parcours' => $parcours,
            'dpeParcours' => $dpeParcours,
            'isEditable' => Access::isEditable($dpeParcours),
            'formation' => $formation,
            'typeDiplome' => $typeDiplome,
            'hasParcours' => $formation->isHasParcours(),
            'typeD' => $typeD,
            'cssDiff' => $cssDiff,
            'stringDifferencesParcours' => $textDifferencesParcours,
            'stringDifferencesParcoursCampagne' => $textDifferencesParcoursCampagne,
            'stringDifferencesFormation' => $textDifferencesFormation,
            'stringDifferencesFormationCampagne' => $textDifferencesFormationCampagne,
            'diffCountLastVersion' => $diffCountLastVersion,
            'diffCountCampagne' => $diffCountCampagne,
            'hasLastVersion' => $hasLastVersion,
            'displayComparaison' => $displayComparaison,
            'canSeeDifferences' => $canSeeDifferences,
        ]);
    }

    #[Route('/{parcours}/lheo-statut', name: 'lheo_status', methods: ['GET'])]
    public function lheoStatus(Parcours $parcours): Response
    {
        $canAccess = false;
        if ($this->isGranted('SHOW', $parcours)
            || ($parcours->getFormation()?->isClassique() === false && $this->isGranted('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION'))
        ) {
            $canAccess = true;
        }
        if (!$canAccess) {
            throw $this->createAccessDeniedException('Vous n\'avez pas accès à ce parcours.');
        }

        return $this->render('parcours_v2/_lheo_status_frame.html.twig', [
            'parcours' => $parcours,
        ]);
    }

    #[Route('/{parcours}/lheo-erreurs', name: 'lheo_errors', methods: ['GET'])]
    public function lheoErrors(
        Parcours                   $parcours,
        LheoXMLv2                  $lheoXML,
        TurboStreamResponseFactory $turboStream,
    ): Response
    {
        $canAccess = false;
        if ($this->isGranted('SHOW', $parcours)
            || ($parcours->getFormation()?->isClassique() === false && $this->isGranted('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION'))
        ) {
            $canAccess = true;
        }
        if (!$canAccess) {
            throw $this->createAccessDeniedException('Vous n\'avez pas accès à ce parcours.');
        }

        $report = $lheoXML->getValidationReport($parcours);

        return $turboStream->streamOpenModalFromTemplates(
            new TranslatableKey('parcours_v2.modal_lheo_errors.title', ['%libelle%' => $parcours->getDisplay()], 'modal'),
            new TranslatableKey('parcours_v2.modal_lheo_errors.subtitle', ['%formation%' => $parcours->getFormation()?->getDisplay() ?? ''], 'modal'),
            'parcours_v2/_modal_lheo_errors.html.twig',
            [
                'parcours' => $parcours,
                'report' => $report,
            ]
        );
    }

    #[Route('/{parcours}/modifier/annee/{annee}', name: 'annee')]
    #[Breadcrumb(menuKey: 'offre.detail_mentions')]
    public function annee(
        Parcours          $parcours,
        Annee             $annee,
        BreadcrumbService $breadcrumb
    ): Response
    {
        if (!$this->isGranted('EDIT', $parcours)) {
            $this->addFlash('danger', 'Le parcours est verrouillé ou vous n\'avez pas les droits de modification.');

            $url = $this->generateUrl('parcours_v2_voir', ['parcours' => $parcours->getId()]);
            $response = $this->redirect($url);
            $response->headers->set('Turbo-Location', $url);

            return $response;
        }

        if ($parcours->getFormation() !== null) {
            $breadcrumb->add(
                $parcours->getFormation()->getDisplay(),
                'formation_v2_voir',
                ['slug' => $parcours->getFormation()->getSlug()]
            );
        }
        $breadcrumb->add(
            $parcours->getDisplay(),
            'parcours_v2_modifier',
            ['parcours' => $parcours->getId()]
        );
        $breadcrumb->add('Année ' . $annee->getOrdre());

        $dpeParcours = GetDpeParcours::getFromParcours($parcours);

        return $this->render('parcours_v2/tabs/_annee.html.twig', [
            'annee' => $annee,
            'parcours' => $parcours,
            'dpeParcours' => $dpeParcours,
            'canEditTab' => Access::isTabEditable($dpeParcours, 'annee'),
        ]);
    }

    #[Route('/{parcours}/modifier/semestre/{semestreParcours}', name: 'semestre')]
    #[Breadcrumb(menuKey: 'offre.detail_mentions')]
    public function semestre(
        ValidationIssueRepository   $validationIssueRepository,
        Request                     $request,
        TypeDiplomeResolver         $typeDiplomeResolver,
        Parcours                    $parcours,
        SemestreParcours            $semestreParcours,
        SemesterValidationRefresher $refresher,
        BreadcrumbService           $breadcrumb
    ): Response
    {
        if (!$this->isGranted('EDIT', $parcours)) {
            $this->addFlash('danger', 'Le parcours est verrouillé ou vous n\'avez pas les droits de modification.');

            $url = $this->generateUrl('parcours_v2_voir', ['parcours' => $parcours->getId()]);
            $response = $this->redirect($url);
            $response->headers->set('Turbo-Location', $url);

            return $response;
        }

        if ($parcours->getFormation() !== null) {
            $breadcrumb->add(
                $parcours->getFormation()->getDisplay(),
                'formation_v2_voir',
                ['slug' => $parcours->getFormation()->getSlug()]
            );
        }
        $breadcrumb->add(
            $parcours->getDisplay(),
            'parcours_v2_modifier',
            ['parcours' => $parcours->getId()]
        );
        $breadcrumb->add('Semestre ' . $semestreParcours->getOrdre());

        // refresh du semestre si dirty
        $refresher->refreshIfDirty($semestreParcours, $parcours);

        $typeD = $typeDiplomeResolver->fromParcours($parcours);
        $dtoSemestre = $typeD->calculStructureSemestre($semestreParcours, $parcours);
        $dpeParcours = GetDpeParcours::getFromParcours($parcours);
        $canEditTab = Access::isTabEditable($dpeParcours, 'semestre');

        $parameters = [
            'semestreParcours' => $semestreParcours,
            'semestre' => $dtoSemestre,
            'parcours' => $parcours,
            'dpeParcours' => $dpeParcours,
            'canEditTab' => $canEditTab,
            'typeD' => $typeD,
            'validationsIssues' => $validationIssueRepository->findBySemestre($dtoSemestre->semestre->getId())
        ];

        // Si la requête vient d'un Turbo Frame (header `Turbo-Frame` présent), renvoyer uniquement le fragment
        if ($request->headers->has('Turbo-Frame')) {
            return $this->render('parcours_v2/tabs/_semestre.html.twig', $parameters);
        }

        $dto = $typeD->calcul($parcours);

        // Sinon renvoyer la page complète (index) qui inclura le fragment dans son corps
        return $this->render('parcours_v2/modifier.html.twig', array_merge($parameters, [
            'tab' => 'semestre',
            'dto' => $dto
        ]));
    }

    #[Route('/{parcours}/modifier/semestre/{semestreParcours}/validation', name: 'semestre_validation')]
    public function semestreValidation(
        TurboStreamResponseFactory $turboStream,
        TypeDiplomeResolver         $typeDiplomeResolver,
        Parcours                    $parcours,
        SemestreParcours            $semestreParcours,
        SemesterValidationRefresher $refresher
    ): Response
    {
        // refresh du semestre si dirty
        $refresher->forceRefresh($semestreParcours, $parcours);

        $typeD = $typeDiplomeResolver->fromParcours($parcours);
        $dtoSemestre = $typeD->calculStructureSemestre($semestreParcours, $parcours);


        //dump($dtoSemestre);

        switch ($dtoSemestre->semestre->getValidationStatus()) {
            case ValidationStatusEnum::VALID:
                $toastMessage = 'Semestre vérifié et conforme';
                $toastType = 'success';
                break;
            case ValidationStatusEnum::INVALID:
            case ValidationStatusEnum::INCOMPLETE:
                $toastMessage = 'Semestre non conforme';
                $toastType = 'danger';
                break;

        }

        $parameters = [
            'semestreParcours' => $semestreParcours,
            'semestre' => $dtoSemestre,
            'parcours' => $parcours,
            'toastMessage' => $toastMessage ?? '',
            'toastType' => $toastType ?? null,
        ];

        return $turboStream->stream('parcours_v2/turbo/semestre_validation.stream.html.twig', $parameters);
    }

    #[Route('/{parcours}/modifier/tabs/{tab}', name: 'tabs')]
    #[Breadcrumb(menuKey: 'offre.detail_mentions')]
    public function tabs(
        TypeDiplomeResolver        $typeDiplomeResolver,
        ParcoursTabStateRepository $statesRepo,
        Parcours                   $parcours,
        string                     $tab,
        Request                    $request,
        BreadcrumbService          $breadcrumb
    ): Response
    {
        $canAccess = false;
        if($this->isGranted('EDIT', $parcours) 
            || (!$parcours->getFormation()->isClassique() && $this->isGranted('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION'))
        ) {
            $canAccess = true;
        }   

        if (!$canAccess) {
            $this->addFlash('danger', 'Le parcours est verrouillé ou vous n\'avez pas les droits de modification.');

            $url = $this->generateUrl('parcours_v2_voir', ['parcours' => $parcours->getId()]);
            $response = $this->redirect($url);
            $response->headers->set('Turbo-Location', $url);

            return $response;
        }

        if ($parcours->getFormation() !== null) {
            $breadcrumb->add(
                $parcours->getFormation()->getDisplay(),
                'formation_v2_voir',
                ['slug' => $parcours->getFormation()->getSlug()]
            );
        }
        $breadcrumb->add(
            $parcours->getDisplay(),
            'parcours_v2_voir',
            ['parcours' => $parcours->getId()]
        );
        $breadcrumb->add('Modifier le parcours');

        $validTabs = ['presentation_formation', 'presentation', 'maquette', 'maquette_pdf', 'descriptif', 'admission', 'et_apres', 'configuration'];
        if (!in_array($tab, $validTabs, true)) {
            throw $this->createNotFoundException('Onglet inconnu : ' . $tab);
        }

        $dpeParcours = GetDpeParcours::getFromParcours($parcours);
        $canEditTab = Access::isTabEditable($dpeParcours, $tab);

        $form = null;
        $tabView = $tab;
        $titre = null;
        $texte_help = null;

        switch ($tab) {
            case 'presentation_formation':
                $titre = 'Présentation de la formation';
                $texte_help = 'Indiquez les éléments de la formation, commun aux parcours';
                break;
            case 'presentation':
                if ($canEditTab) {
                    $form = $this->createForm(ParcoursStep1Type::class, $parcours);
                }
                $titre = 'Présentation du parcours';
                $texte_help = 'Indiquez les éléments du parcours';
                break;
            case 'maquette':
                if ($canEditTab) {
                    $form = $this->createForm(ParcoursStep3Type::class, $parcours, [
                        'typeDiplome' => $parcours->getFormation()?->getTypeDiplome()
                    ]);
                }
                $titre = 'Structure de la maquette';
                $texte_help = '...??...';
                break;
            case 'descriptif':
                if ($canEditTab) {
                    $form = $this->createForm(ParcoursStep2Type::class, $parcours, [
                        'typeDiplome' => $parcours->getTypeDiplome()
                    ]);
                }
                $titre = 'Descriptif du parcours';
                $texte_help = 'Description du parcours';
                break;
            case 'admission':
                if ($canEditTab) {
                    $form = $this->createForm(ParcoursStep5Type::class, $parcours);
                }
                $titre = 'Admission au parcours';
                $texte_help = '...';
                break;
            case 'et_apres':
                if ($canEditTab) {
                    $form = $this->createForm(ParcoursStep6Type::class, $parcours);
                }
                $titre = 'Et après le parcours';
                $texte_help = '...';
                break;
            case 'configuration':
                if ($canEditTab) {
                    $form = $this->createForm(ParcoursStep7Type::class, $parcours);
                }
                $titre = 'Configuration du parcours';
                $texte_help = '...';
                break;
        }

        $tabStates = $statesRepo->indexByTabKey($parcours);
        $typeD = $typeDiplomeResolver->fromParcours($parcours);
        $isCompetencesImposees = $typeD->hasReferentielCompetencesImpose($parcours);

        $parameters = [
            'parcours' => $parcours,
            'dpeParcours' => $dpeParcours,
            'canEditTab' => $canEditTab,
            'form' => $form?->createView(),
            'titre' => $titre,
            'typeD' => $typeD,
            'isCompetencesImposees' => $isCompetencesImposees,
            'texte_help' => $texte_help,
            'tabStates' => $tabStates,
            'typeDiplome' => $parcours->getFormation()?->getTypeDiplome(),
        ];

        // Si la requête vient d'un Turbo Frame (header `Turbo-Frame` présent), renvoyer uniquement le fragment
        if ($request->headers->has('Turbo-Frame')) {
            return $this->render('parcours_v2/tabs/_' . $tabView . '.html.twig', $parameters);
        }

        $dto = $typeD->calcul($parcours); //todo: un dto plus léger pour juste la structure...

        // Sinon renvoyer la page complète (index) qui inclura le fragment dans son corps
        return $this->render('parcours_v2/modifier.html.twig', array_merge($parameters, [
            'tab' => $tabView,
            'dto' => $dto
        ]));
    }

    #[Route('/{parcours}/supprimer', name: 'supprimer', methods: ['GET'])]
    public function supprimer(
        Parcours $parcours,
        Request $request,
        ParcoursDeleteService $deleteService,
        BreadcrumbService $breadcrumb,
        TurboStreamResponseFactory $turboStream,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $formation = $parcours->getFormation();
        if ($formation !== null) {
            $breadcrumb->add(
                $formation->getDisplay(),
                'formation_v2_voir',
                ['slug' => $formation->getSlug()]
            );
        }
        $breadcrumb->add(
            $parcours->getDisplay(),
            'parcours_v2_voir',
            ['parcours' => $parcours->getId()]
        );
        $breadcrumb->add('Suppression définitive');

        $analysis = $deleteService->analyze($parcours);

        $isTurbo = $request->getPreferredFormat() === 'turbo-stream'
            || str_contains((string)$request->headers->get('Accept', ''), 'text/vnd.turbo-stream.html')
            || $request->isXmlHttpRequest();

        if ($isTurbo) {
            return $turboStream->streamOpenModalFromTemplates(
                'Supprimer définitivement le parcours',
                $parcours->getLibelle(),
                'parcours_v2/_modal_delete.html.twig',
                [
                    'parcours' => $parcours,
                    'formation' => $formation,
                    'analysis' => $analysis,
                ],
                'parcours_v2/_modal_delete_footer.html.twig',
                [
                    'parcours' => $parcours,
                ]
            );
        }

        return $this->render('parcours_v2/supprimer.html.twig', [
            'parcours' => $parcours,
            'formation' => $formation,
            'analysis' => $analysis,
        ]);
    }

    #[Route('/{parcours}/supprimer', name: 'supprimer_post', methods: ['POST'])]
    public function supprimerPost(
        Parcours $parcours,
        Request $request,
        ParcoursDeleteService $deleteService,
        TurboStreamResponseFactory $turboStream,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $isTurbo = $request->getPreferredFormat() === 'turbo-stream'
            || str_contains((string)$request->headers->get('Accept', ''), 'text/vnd.turbo-stream.html')
            || $request->isXmlHttpRequest();

        $csrfToken = (string)$request->request->get('_token', $request->request->get('csrf_token', ''));
        if (!$this->isCsrfTokenValid('parcours_delete_' . $parcours->getId(), $csrfToken)) {
            if ($isTurbo) {
                return $turboStream->streamToastError('Token CSRF invalide ou expiré.');
            }
            $this->addFlash('danger', 'Token CSRF invalide ou expiré.');
            return $this->redirectToRoute('parcours_v2_supprimer', ['parcours' => $parcours->getId()]);
        }

        $analysis = $deleteService->analyze($parcours);
        $confirmationText = trim((string)$request->request->get('confirmation_text', ''));
        $expectedText = trim($parcours->getLibelle() ?? '');

        if (mb_strtoupper($confirmationText) !== mb_strtoupper($expectedText) && mb_strtoupper($confirmationText) !== 'SUPPRIMER') {
            $msg = sprintf('Le texte saisi (« %s ») ne correspond pas au libellé du parcours (« %s ») ou à « SUPPRIMER ». La suppression a été annulée.', $confirmationText, $expectedText);
            if ($isTurbo) {
                return $turboStream->streamToastError($msg);
            }
            $this->addFlash('danger', $msg);
            return $this->redirectToRoute('parcours_v2_supprimer', ['parcours' => $parcours->getId()]);
        }

        $force = (bool)$request->request->get('force', false);
        if ($analysis->hasSharedDependencies() && !$force) {
            $msg = 'Des dépendances partagées ont été détectées. Vous devez cocher la confirmation explicite de forçage pour supprimer ce parcours.';
            if ($isTurbo) {
                return $turboStream->streamToastError($msg);
            }
            $this->addFlash('danger', $msg);
            return $this->redirectToRoute('parcours_v2_supprimer', ['parcours' => $parcours->getId()]);
        }

        $formation = $parcours->getFormation();
        $formationSlug = $formation?->getSlug();
        $libelle = $parcours->getLibelle();
        $parcoursId = $parcours->getId();

        try {
            $deleteService->delete($parcours, $force);
        } catch (Throwable $e) {
            $logger->error(
                'Échec de la suppression du parcours ID {id} ({libelle}) : {error}',
                [
                    'id' => $parcoursId,
                    'libelle' => $libelle,
                    'error' => $e->getMessage(),
                    'exception' => $e,
                ]
            );
            $errorMsg = DeleteExceptionFormatter::format($libelle ?? ('Parcours #' . $parcoursId), $e);
            if ($isTurbo) {
                return $turboStream->streamToastError($errorMsg);
            }
            $this->addFlash('danger', $errorMsg);

            return $this->redirectToRoute('parcours_v2_supprimer', ['parcours' => $parcoursId]);
        }

        $flashMsg = sprintf('Le parcours « %s » a été définitivement supprimé.', $libelle);
        $this->addFlash('success', $flashMsg);

        $referer = (string)$request->headers->get('referer', '');
        if ($referer !== '' && !str_contains($referer, '/supprimer')) {
            $redirectUrl = $referer;
        } elseif ($formationSlug !== null && str_contains($referer, '/offre/')) {
            $redirectUrl = $this->generateUrl('offre_v2_configurer', ['slug' => $formationSlug]);
        } elseif ($formationSlug !== null) {
            $redirectUrl = $this->generateUrl('formation_v2_voir', ['slug' => $formationSlug]);
        } else {
            $redirectUrl = $this->generateUrl('offre_v2_index');
        }

        if ($isTurbo) {
            $dpesParcours = [];
            if ($formation !== null) {
                $entityManager->refresh($formation);
                foreach ($formation->getParcours() as $p) {
                    $dpe = GetDpeParcours::getFromParcours($p);
                    if ($dpe !== null) {
                        $dpesParcours[$p->getId()] = $dpe;
                    }
                }
            }

            return $turboStream->stream('parcours_v2/turbo/delete_success.stream.html.twig', [
                'redirectUrl' => $redirectUrl,
                'parcoursId' => $parcoursId,
                'toastMessage' => $flashMsg,
                'formation' => $formation,
                'dpesParcours' => $dpesParcours,
            ]);
        }

        return $this->redirect($redirectUrl);
    }

    #[Route('/{parcours}/dupliquer', name: 'dupliquer', methods: ['GET'])]
    public function dupliquer(
        Parcours $parcours,
        Request $request,
        ParcoursDuplicationService $duplicationService,
        ParcoursAccessExplainer $accessExplainer,
        BreadcrumbService $breadcrumb,
        TurboStreamResponseFactory $turboStream,
    ): Response {
        if (!$this->isGranted('EDIT', $parcours) && !$this->isGranted('ROLE_ADMIN')) {
            $reason = $accessExplainer->explainEditDenial($parcours);
            $this->addFlash('danger', $reason);
            return $this->redirectToRoute('parcours_v2_voir', ['parcours' => $parcours->getId()]);
        }

        $formation = $parcours->getFormation();
        if ($formation !== null) {
            $breadcrumb->add(
                $formation->getDisplay(),
                'formation_v2_voir',
                ['slug' => $formation->getSlug()]
            );
        }
        $breadcrumb->add(
            $parcours->getDisplay(),
            'parcours_v2_voir',
            ['parcours' => $parcours->getId()]
        );
        $breadcrumb->add('Dupliquer le parcours');

        $from = (string) $request->query->get('from', '');

        $analysis = $duplicationService->analyze($parcours);

        $config = new ParcoursDuplicationConfig();
        $config->nouveauLibelle = sprintf('%s (copie)', (string) $parcours->getLibelle());
        if ($parcours->getSigle() !== null && trim($parcours->getSigle()) !== '') {
            $config->nouveauSigle = sprintf('%s-C', trim($parcours->getSigle()));
        }

        $form = $this->createForm(ParcoursDuplicationType::class, $config, [
            'action' => $this->generateUrl('parcours_v2_dupliquer_post', array_filter([
                'parcours' => $parcours->getId(),
                'from' => $from !== '' ? $from : null,
            ])),
        ]);

        $isTurbo = $request->getPreferredFormat() === 'turbo-stream'
            || str_contains((string) $request->headers->get('Accept', ''), 'text/vnd.turbo-stream.html')
            || $request->isXmlHttpRequest();

        if ($isTurbo) {
            return $turboStream->streamOpenModalFromTemplates(
                'Dupliquer le parcours',
                $parcours->getLibelle(),
                'parcours_v2/_modal_dupliquer.html.twig',
                [
                    'parcours' => $parcours,
                    'formation' => $formation,
                    'analysis' => $analysis,
                    'form' => $form->createView(),
                    'from' => $from,
                ],
                'parcours_v2/_modal_dupliquer_footer.html.twig',
                [
                    'parcours' => $parcours,
                ]
            );
        }

        return $this->render('parcours_v2/dupliquer.html.twig', [
            'parcours' => $parcours,
            'formation' => $formation,
            'analysis' => $analysis,
            'form' => $form->createView(),
            'from' => $from,
        ]);
    }

    #[Route('/{parcours}/dupliquer', name: 'dupliquer_post', methods: ['POST'])]
    public function dupliquerPost(
        Parcours $parcours,
        Request $request,
        ParcoursDuplicationService $duplicationService,
        ParcoursAccessExplainer $accessExplainer,
        TurboStreamResponseFactory $turboStream,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$this->isGranted('EDIT', $parcours) && !$this->isGranted('ROLE_ADMIN')) {
            $reason = $accessExplainer->explainEditDenial($parcours);
            $this->addFlash('danger', $reason);
            return $this->redirectToRoute('parcours_v2_voir', ['parcours' => $parcours->getId()]);
        }

        $from = (string) ($request->query->get('from') ?? $request->request->get('from', ''));

        $isTurbo = $request->getPreferredFormat() === 'turbo-stream'
            || str_contains((string) $request->headers->get('Accept', ''), 'text/vnd.turbo-stream.html')
            || $request->isXmlHttpRequest();

        $config = new ParcoursDuplicationConfig();
        $form = $this->createForm(ParcoursDuplicationType::class, $config);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            $errorMessage = 'Les données du formulaire sont invalides.';
            foreach ($form->getErrors(true) as $error) {
                $errorMessage = $error->getMessage();
                break;
            }

            if ($isTurbo) {
                return $turboStream->streamToastError($errorMessage);
            }
            $this->addFlash('danger', $errorMessage);
            return $this->redirectToRoute('parcours_v2_dupliquer', array_filter([
                'parcours' => $parcours->getId(),
                'from' => $from !== '' ? $from : null,
            ]));
        }

        $user = $this->getUser();
        if (!$user instanceof \App\Entity\User) {
            throw $this->createAccessDeniedException('Utilisateur non connecté.');
        }

        $campagneCollecte = $this->getCampagneCollecte();
        $result = $duplicationService->duplicate($parcours, $config, $user, $campagneCollecte);

        if (!$result->success || $result->nouveauParcours === null) {
            $err = $result->errorMessage ?? 'Une erreur est survenue lors de la duplication.';
            if ($isTurbo) {
                return $turboStream->streamToastError($err);
            }
            $this->addFlash('danger', $err);
            return $this->redirectToRoute('parcours_v2_dupliquer', array_filter([
                'parcours' => $parcours->getId(),
                'from' => $from !== '' ? $from : null,
            ]));
        }

        $flashMsg = sprintf(
            'Le parcours « %s » a été dupliqué avec succès (%d semestres, %d UEs, %d ECs, %d fiches matières).',
            (string) $result->nouveauParcours->getLibelle(),
            $result->createdCounts['semestres'] ?? 0,
            $result->createdCounts['ues'] ?? 0,
            $result->createdCounts['ecs'] ?? 0,
            $result->createdCounts['fiches_matieres'] ?? 0
        );
        $this->addFlash('success', $flashMsg);

        // Si la duplication a été déclenchée depuis la liste des parcours de la formation
        $formation = $result->nouveauParcours->getFormation();
        if ($from === 'formation_detail' && $isTurbo && $formation !== null) {
            $entityManager->refresh($formation);
            $parcourss = $formation->getParcours();
            $dpesParcours = [];
            foreach ($parcourss as $p) {
                $dpesParcours[$p->getId()] = \App\Classes\GetDpeParcours::getFromParcours($p);
            }

            return $turboStream->stream('parcours_v2/turbo/duplication_formation_success.stream.html.twig', [
                'formation' => $formation,
                'parcours' => $parcourss,
                'dpesParcours' => $dpesParcours,
                'toastMessage' => $flashMsg,
            ]);
        }

        $redirectUrl = $this->generateUrl('parcours_v2_voir', ['parcours' => $result->nouveauParcours->getId()]);

        if ($isTurbo) {
            return $turboStream->stream('parcours_v2/turbo/duplication_success.stream.html.twig', [
                'redirectUrl' => $redirectUrl,
                'toastMessage' => $flashMsg,
            ]);
        }

        return $this->redirect($redirectUrl);
    }

    #[Route('/{parcours}/maquette_pdf', name: 'maquette_pdf')]
    public function uploadMaquettePdf(
        Parcours $parcours, 
        Request $r,
        SecureUploadService $uploadService,
        EntityManagerInterface $em,
        TurboStreamResponseFactory $turboStream,
        Filesystem $fs,
    ) {
        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('EDIT', $parcours)) {
            throw $this->createAccessDeniedException('Vous n\'avez pas accès à la modification de ce parcours.');
        }

        if($r->headers->has('Turbo-Frame')) {
            if($parcours->getMaquettePdf() !== null) {
                $filePath = __DIR__ . "/../../../public/uploads/maquettes/" . $parcours->getMaquettePdf(); 
                if($fs->exists($filePath)) {
                    $fs->remove($filePath);
                }
            }
            $file = $uploadService->uploadFromRequest($r, 'maquettePdf', 'maquettes');
            $parcours->setMaquettePdf($file->getStoredFilename());
            $parcours->setMaquettePdfNomOriginal($file->getOriginalFilename());
            $em->flush();
            
            return $turboStream->stream('parcours_v2/tabs/_maquette_pdf_success.stream.html.twig', [
                'pdfNomOriginal' => $parcours->getMaquettePdfNomOriginal(),
                'parcours_id' => $parcours->getId(),
            ]);
        }
    }

    #[Route('/{parcours}/maquette_pdf/delete', name: 'delete_maquette_pdf')]
    public function deleteMaquettePdf(
        Parcours $parcours, 
        Request $r,
        Filesystem $fs,
        TurboStreamResponseFactory $turbo,
        EntityManagerInterface $em,
    ) {
        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('EDIT', $parcours)) {
            throw $this->createAccessDeniedException('Vous n\'avez pas accès à la modification de ce parcours.');
        }

        if($r->headers->has('Turbo-Frame')) {
            if($parcours->getMaquettePdf() !== null) {
                $file = __DIR__ . "/../../../public/uploads/maquettes/" . $parcours->getMaquettePdf();
                if($fs->exists($file)) {
                    $parcours->setMaquettePdfNomOriginal(null);
                    $parcours->setMaquettePdf(null);
                    $fs->remove($file);
                    $em->flush();
                }
            }

            return $turbo->stream('parcours_v2/tabs/_maquette_pdf.delete.stream.html.twig'); 
        }
    }

    #[Route('/{parcours}/maquette_pdf/show', name: 'show_maquette_pdf')]
    public function showMaquettePdf(Parcours $parcours, Filesystem $fs) {
        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('SHOW', $parcours)) {
            throw $this->createAccessDeniedException('Vous n\'avez pas accès à ce parcours.');
        }

        $filePath = __DIR__ . "/../../../public/uploads/maquettes/" . $parcours->getMaquettePdf();
        if($fs->exists($filePath)) {
            return new BinaryFileResponse(
                $filePath, 
                status: 200,
                headers: [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename=' . $parcours->getMaquettePdfNomOriginal()
                ]
            );
        }
        else {
            return new JsonResponse(['error' => 'File not found']);
        }
    }
}
