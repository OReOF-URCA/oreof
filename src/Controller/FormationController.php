<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Controller/FormationController.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 17/03/2023 22:08
 */

namespace App\Controller;

use App\Classes\GetDpeParcours;
use App\Classes\GetFormations;
use App\Classes\MentionProcess;
use App\Classes\verif\FormationState;
use App\Classes\verif\ParcoursState;
use App\DTO\StatsFichesMatieres;
use App\Entity\Composante;
use App\Entity\Formation;
use App\Entity\FormationVersioning;
use App\Entity\ParcoursVersioning;
use App\Entity\User;
use App\Entity\UserProfil;
use App\Entity\Constantes;
use App\Enums\TypeModificationDpeEnum;
use App\Events\AddCentreFormationEvent;
use App\Form\FormationSesType;
use App\Repository\AccreditationRepository;
use App\Repository\ComposanteRepository;
use App\Repository\DomaineRepository;
use App\Repository\DpeParcoursRepository;
use App\Repository\FicheMatiereRepository;
use App\Repository\FormationRepository;
use App\Repository\MentionRepository;
use App\Repository\ProfilRepository;
use App\Repository\ParcoursRepository;
use App\Repository\TypeDiplomeRepository;
use App\TypeDiplome\TypeDiplomeResolver;
use App\Repository\UserRepository;
use App\Service\VersioningFormation;
use App\Service\VersioningParcours;
use App\Utils\Access;
use App\Utils\JsonRequest;
use App\Utils\TurboStreamResponseFactory;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Jfcherng\Diff\DiffHelper;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\WorkflowInterface;
use App\Navigation\Breadcrumb\Attribute\Breadcrumb;
use App\Navigation\Breadcrumb\Breadcrumb as BreadcrumbService;

#[Route('/formation')]
class FormationController extends BaseController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    )
    {
    }

    #[Route('/', name: 'app_formation_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('formation/index.html.twig');
    }

    #[Route('/liste-cfvu', name: 'app_formation_liste_cfvu', methods: ['GET'])]
    public function listeCfvu(
        UserRepository        $userRepository,
        FormationRepository   $formationRepository,
        MentionRepository     $mentionRepository,
        ComposanteRepository  $composanteRepository,
        TypeDiplomeRepository $typeDiplomeRepository,
        MentionProcess        $validationProcess,
        Request               $request,
    ): Response {
        if (!$this->canAccessCfvu()) {
            throw $this->createAccessDeniedException('Accès réservé aux membres de la CFVU et administrateurs.');
        }

        $campagne = $this->getCampagneCollecte();
        $params = $request->query->all();

        $tFormations = $formationRepository->findBySearchAndCfvu(
            $params['q'] ?? null,
            $campagne,
            $params
        );

        $nbFormations = count($tFormations);
        $nbParcours = 0;
        foreach ($tFormations as $formation) {
            foreach ($formation->getParcours() as $parcours) {
                $dpeP = $parcours->getDpeParcoursPourCampagne($campagne);
                if ($dpeP !== null && array_key_first($dpeP->getEtatValidation()) === 'soumis_cfvu') {
                    $nbParcours++;
                }
            }
        }

        return $this->render('formation/_liste.html.twig', [
            'nbFormations' => $nbFormations,
            'nbParcours' => $nbParcours,
            'responsables' => $userRepository->findUserWithResponsabilites(),
            'formations' => $tFormations,
            'mentions' => $mentionRepository->findBy([], ['libelle' => 'ASC']),
            'composantes' => $composanteRepository->findPorteuse(),
            'typeDiplomes' => $typeDiplomeRepository->findBy([], ['libelle' => 'ASC']),
            'params' => $params,
            'isCfvu' => true,
            'isConseilComposante' => false,
            'process' => $validationProcess->getProcess(),
        ]);
    }

    #[Route('/liste-conseil-composante', name: 'app_formation_liste_conseil_composante', methods: ['GET'])]
    public function listeConseilComposante(
        UserRepository        $userRepository,
        FormationRepository   $formationRepository,
        MentionRepository     $mentionRepository,
        ComposanteRepository  $composanteRepository,
        TypeDiplomeRepository $typeDiplomeRepository,
        MentionProcess        $validationProcess,
        Request               $request,
    ): Response {
        if (!$this->canAccessConseilComposante($composanteRepository)) {
            throw $this->createAccessDeniedException('Accès réservé aux membres des conseils de composante.');
        }

        $user = $this->getUser();
        $campagne = $this->getCampagneCollecte();
        $params = $request->query->all();

        $accessibleComposantes = $this->getAuthorizedComposantes($composanteRepository);
        if (empty($accessibleComposantes)) {
            throw $this->createAccessDeniedException('Accès réservé aux membres autorisés d\'une composante.');
        }

        // Si l'utilisateur a choisi une composante, s'assurer qu'elle fait bien partie des composantes autorisées
        if (!empty($params['composantePorteuse'])) {
            $requestedId = (int) $params['composantePorteuse'];
            $isAuthorized = false;
            foreach ($accessibleComposantes as $c) {
                if ($c->getId() === $requestedId) {
                    $isAuthorized = true;
                    break;
                }
            }
            if (!$isAuthorized) {
                throw $this->createAccessDeniedException('Vous n\'êtes pas autorisé sur cette composante.');
            }
        } elseif (count($accessibleComposantes) === 1) {
            $params['composantePorteuse'] = (string) $accessibleComposantes[0]->getId();
        }

        $tFormations = $formationRepository->findBySearchAndConseilComposante(
            $params['q'] ?? null,
            $campagne,
            $params,
            $accessibleComposantes
        );

        $nbFormations = count($tFormations);
        $nbParcours = 0;
        foreach ($tFormations as $formation) {
            foreach ($formation->getParcours() as $parcours) {
                $dpeP = $parcours->getDpeParcoursPourCampagne($campagne);
                if ($dpeP !== null && array_key_first($dpeP->getEtatValidation()) === 'soumis_conseil') {
                    $nbParcours++;
                }
            }
        }

        return $this->render('formation/_liste.html.twig', [
            'nbFormations' => $nbFormations,
            'nbParcours' => $nbParcours,
            'responsables' => $userRepository->findUserWithResponsabilites(),
            'formations' => $tFormations,
            'mentions' => $mentionRepository->findBy([], ['libelle' => 'ASC']),
            'composantes' => $accessibleComposantes,
            'typeDiplomes' => $typeDiplomeRepository->findBy([], ['libelle' => 'ASC']),
            'params' => $params,
            'isCfvu' => false,
            'isConseilComposante' => true,
            'process' => $validationProcess->getProcess(),
        ]);
    }

    #[Route('/liste', name: 'app_formation_liste', methods: ['GET'])]
    public function liste(
        UserRepository $userRepository,
        GetFormations         $getFormations,
        MentionRepository     $mentionRepository,
        ComposanteRepository  $composanteRepository,
        TypeDiplomeRepository $typeDiplomeRepository,
        MentionProcess                $validationProcess,
        Request               $request,
    ): Response {
        $isEtablissement = $getFormations->isEtablissement();
        $classiqueParam = $request->query->get('classique');
        $isTabClassique = in_array($classiqueParam, ['true', 'false'], true);
        $classique = null;
        if ($classiqueParam !== null && $classiqueParam !== '') {
            $classique = filter_var($classiqueParam, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($classique === null) {
                $classique = $classiqueParam === '1';
            }
        }

        if ($isEtablissement) {
            $responsables = $userRepository->findUserWithResponsabilites();
            $mentions = $mentionRepository->findBy([], ['libelle' => 'ASC']);
            $composantes = $composanteRepository->findPorteuse();
            $criteria = [];
            if ($classique !== null) {
                $criteria['classique'] = $classique;
            }
            $typeDiplomes = $typeDiplomeRepository->findBy($criteria, ['libelle' => 'ASC']);
        } else {
            $baseFormations = $getFormations->getBaseFormations(
                $this->getUser(),
                $this->getCampagneCollecte()
            );
            if ($classique !== null) {
                $baseFormations = array_filter(
                    $baseFormations,
                    static fn (Formation $f) => $f->isClassique() === $classique
                );
            }
            $filterOptions = $getFormations->getFilterOptions($baseFormations);
            $responsables = $filterOptions['responsables'];
            $mentions = $filterOptions['mentions'];
            $composantes = $filterOptions['composantes'];
            $typeDiplomes = $filterOptions['typeDiplomes'];
        }

        $params = $request->query->all();
        if ($classique !== null) {
            $params['classique'] = $classique ? '1' : '0';
        }

        $tFormations = $getFormations->getFormations(
            $this->getUser(),
            $this->getCampagneCollecte(),
            $params
        );

        $nbFormations = count($tFormations);
        //comtper le nombre de parcours par formation
        $nbParcours = 0;
        foreach ($tFormations as $formation) {
            $nbParcours += count($formation->getParcours());
        }

        $templateParams = $request->query->all();
        if ($isTabClassique) {
            unset($templateParams['classique']);
        }

        return $this->render('formation/_liste.html.twig', [
            'nbFormations' => $nbFormations,
            'nbParcours' => $nbParcours,
            'responsables' => $responsables,
            'formations' => $tFormations,
            'mentions' => $mentions,
            'composantes' => $composantes,
            'typeDiplomes' => $typeDiplomes,
            'params' => $templateParams,
            'showClassiqueFilter' => !$isTabClassique,
            'isCfvu' => false,
            'isConseilComposante' => false,
            'process' => $validationProcess->getProcess()
        ]);
    }

    #[Route('/detail/parcours/', name: 'app_parcours_formation_detail', methods: ['GET'])]
    public function parcoursFormation(
        Request $request,
        FormationRepository $formationRepository,
    ): Response {
        if ($request->query->has('formation')) {
            $formation = $formationRepository->find($request->query->get('formation'));
            if ($formation === null) {
                throw new Exception('Formation non trouvée');
            }
        } else {
            throw new Exception('Formation non trouvée');
        }

        $parcourss = $formation->getParcours();

        $dpesParcours = [];

        foreach ($parcourss as $parcours) {
            $dpesParcours[$parcours->getId()] = GetDpeParcours::getFromParcours($parcours);
        }

        return $this->render('formation/_parcoursFormation.html.twig', [
            'formation' => $formation,
            'parcours' => $parcourss,
            'dpesParcours' => $dpesParcours,
        ]);
    }

    #[Route('/fiches/liste', name: 'app_fiches_formation_liste', methods: ['GET'])]
    public function fichesFormation(
        UserRepository         $userRepository,
        GetFormations          $getFormations,
        MentionRepository      $mentionRepository,
        ComposanteRepository   $composanteRepository,
        TypeDiplomeRepository  $typeDiplomeRepository,
        FormationRepository $formationRepository,
        FicheMatiereRepository $ficheMatiereRepository,
        Request                $request,
    ): Response {
        $user = $this->getUser();
        $campagne = $this->getCampagneCollecte();
        $isAdmin = $this->isGranted('ROLE_ADMIN');

        $classiqueParam = $request->query->get('classique');
        $classique = null;
        if ($classiqueParam !== null && $classiqueParam !== '') {
            $classique = filter_var($classiqueParam, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($classique === null) {
                $classique = $classiqueParam === '1';
            }
        }

        $params = $request->query->all();
        if ($classique !== null) {
            $params['classique'] = $classique ? '1' : '0';
        }

        if ($isAdmin) {
            $responsables = $userRepository->findUserWithResponsabilites();
            $mentions = $mentionRepository->findBy([], ['libelle' => 'ASC']);
            $composantes = $composanteRepository->findPorteuse();
            $criteria = [];
            if ($classique !== null) {
                $criteria['classique'] = $classique;
            }
            $typeDiplomes = $typeDiplomeRepository->findBy($criteria, ['libelle' => 'ASC']);

            $tFormations = $formationRepository->findBySearch($params['q'] ?? null, $campagne, $params);
            $stats = $ficheMatiereRepository->getStatsForFormations($tFormations, $campagne);
        } else {
            $dpeFormations = [];
            $rfFormations = [];
            $rpFormations = [];
            $profilFormations = [];

            if ($user instanceof User) {
                if ($user->getComposanteResponsableDpe()->count() > 0) {
                    $dpeFormations = $formationRepository->findByComposanteDpe($user, $campagne);
                }
                $rfFormations = $formationRepository->findByResponsableOuCoResponsable($user, $campagne);
                $rpFormations = $formationRepository->findByResponsableOuCoResponsableParcours($user, $campagne, []);

                foreach ($user->getUserProfils() as $profil) {
                    if ($profil->getFormation() !== null && $profil->getFormation()->getDpe()?->getId() === $campagne->getId()) {
                        $profilFormations[] = $profil->getFormation();
                    }
                }

                if ($this->isGranted('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION')) {
                    $profilFormations = array_merge(
                        $profilFormations,
                        $formationRepository->findBySearch(null, $campagne, ['classique' => '0'])
                    );
                }
            }

            $teacherFormations = ($user instanceof User)
                ? $formationRepository->findByResponsableFicheMatiere($user, $campagne)
                : [];

            $isGestionnaire = !empty($dpeFormations) || !empty($rfFormations) || !empty($rpFormations) || !empty($profilFormations);

            if ($isGestionnaire) {
                $merged = array_merge($dpeFormations, $rfFormations, $rpFormations, $profilFormations, $teacherFormations);
                $unrestrictedFormationIds = array_map(
                    static fn(Formation $f) => (int)$f->getId(),
                    array_merge($dpeFormations, $rfFormations, $rpFormations, $profilFormations)
                );
            } else {
                $merged = $teacherFormations;
                $unrestrictedFormationIds = [];
            }

            $baseFormations = [];
            foreach ($merged as $f) {
                if ($f instanceof Formation && $f->getId() !== null) {
                    $baseFormations[(int)$f->getId()] = $f;
                }
            }

            if ($classique !== null) {
                $baseFormations = array_filter(
                    $baseFormations,
                    static fn (Formation $f) => $f->isClassique() === $classique
                );
            }

            $filterOptions = $getFormations->getFilterOptions($baseFormations);
            $responsables = $filterOptions['responsables'];
            $mentions = $filterOptions['mentions'];
            $composantes = $filterOptions['composantes'];
            $typeDiplomes = $filterOptions['typeDiplomes'];

            $tFormations = $getFormations->filterAndSortFormations($baseFormations, $params);

            $stats = $ficheMatiereRepository->getStatsForFormations(
                $tFormations,
                $campagne,
                $user instanceof User ? $user : null,
                $unrestrictedFormationIds
            );
        }

        return $this->render('formation/_fichesListe.html.twig', [
            'formations' => $tFormations,
            'responsables' => $responsables,
            'mentions' => $mentions,
            'composantes' => $composantes,
            'typeDiplomes' => $typeDiplomes,
            'params' => $request->query->all(),
            'isCfvu' => false,
            'isConseilComposante' => false,
            'stats' => $stats,
        ]);
    }

    #[Route('/liste/{composante}', name: 'app_formation_liste_composante', methods: ['GET'])]
    public function listeComposante(
        UserRepository $userRepository,
        MentionProcess        $validationProcess,
        MentionRepository     $mentionRepository,
        TypeDiplomeRepository $typeDiplomeRepository,
        ComposanteRepository  $composanteRepository,
        FormationRepository   $formationRepository,
        Composante            $composante,
        Request               $request
    ): Response {
        $q = $request->query->get('q') ?? null;

        $formations = $formationRepository->findBySearch(
            $q,
            $this->getCampagneCollecte(),
            $request->query->all(),
            $composante
        );

        $nbParcours = 0;
        foreach ($formations as $formation) {
            $nbParcours += count($formation->getParcours());
        }

        return $this->render('formation/_liste.html.twig', [
            'formations' => $formations,
            'nbFormations' => count($formations),
            'nbParcours' => $nbParcours,
            'params' => $request->query->all(),
            'isCfvu' => false,
            'isConseilComposante' => false,
            'composantes' => $composanteRepository->findPorteuse(),
            'typeDiplomes' => $typeDiplomeRepository->findAll(),
            'mentions' => $mentionRepository->findAll(),
            'process' => $validationProcess->getProcess(),
            'responsables' => $userRepository->findAll()
        ]);
    }

    #[Route('/creer', name: 'app_formation_new', methods: ['GET', 'POST'])]
    #[Breadcrumb(menuKey: 'pilotage.gestion_offre')]
    #[Breadcrumb(label: 'Créer une formation')]
    public function new(
        WorkflowInterface $dpeParcoursWorkflow,
        ProfilRepository $profilRepository,
        MentionRepository    $mentionRepository,
        Request              $request,
        FormationRepository  $formationRepository,
        TypeDiplomeRepository $typeDiplomeRepository,
        TypeDiplomeResolver  $typeDiplomeResolver,
        DomaineRepository    $domaineRepository,
        ParcoursRepository   $parcoursRepository,
        EventDispatcherInterface $eventDispatcher,
    ): Response {
        $canAccess = false;
        if($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION')) {
            $canAccess = true;
        }
        if(!$canAccess) {
            throw $this->createAccessDeniedException();
        }

        $typeDiplomeId = $request->query->get('typeDiplome') ?? $request->request->get('typeDiplome');
        $selectedTypeDiplome = null;
        $form = null;
        $formation = null;
        $formTemplate = null;

        if ($typeDiplomeId !== null) {
            $selectedTypeDiplome = $typeDiplomeRepository->find($typeDiplomeId);
            if ($selectedTypeDiplome !== null) {
                // Exclusion des type diplômes classiques de la saisie générique
                if($selectedTypeDiplome->isClassique() === true && !$this->isGranted('ROLE_ADMIN')) {
                  return new Response('', Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                $handler = $typeDiplomeResolver->fromTypeDiplome($selectedTypeDiplome);
                $formTypeClass = $handler->getFormationFormType();
                $formTemplate = $handler->getFormationFormTemplate();

                $context = [
                    'user' => $this->getUser(),
                    'campagne' => $this->getCampagneCollecte(),
                    'typeDiplome' => $selectedTypeDiplome,
                    'is_admin' => $this->isGranted('ROLE_ADMIN'),
                    'action' => $this->generateUrl('app_formation_new', $request->query->all()),
                    'entityManager' => $this->entityManager,
                    'mentionRepository' => $mentionRepository,
                    'formationRepository' => $formationRepository,
                    'parcoursRepository' => $parcoursRepository,
                    'profilRepository' => $profilRepository,
                    'workflow' => $dpeParcoursWorkflow,
                    'eventDispatcher' => $eventDispatcher,
                    'controller' => $this,
                    'router' => $this->container->get('router'),
                ];

                $formOptions = $handler->getFormationFormOptions($context);
                $formData = $formOptions['data'] ?? null;
                unset($formOptions['data']);

                $form = $this->createForm($formTypeClass, $formData, $formOptions);
                $form->handleRequest($request);

                if ($form->isSubmitted()) {
                    if ($form->isValid()) {
                        $response = $handler->handleFormationSubmission($form, $request, $context);
                        if ($response instanceof Response) {
                            return $response;
                        }
                    }

                    $errorMessage = $this->getFormErrorsMessage($form);
                    $this->addFlash('toast', [
                        'type' => 'danger',
                        'text' => $errorMessage,
                        'title' => 'Formulaire incomplet ou invalide',
                    ]);
                    $this->addFlash('danger', $errorMessage);
                }

                // If form is passed with data bound, we can retrieve the formation entity if mapped
                if ($formData instanceof Formation) {
                    $formation = $formData;
                }
            }
        }

        $formErrorsList = ($form !== null && $form->isSubmitted() && !$form->isValid())
            ? $this->getFormErrorsList($form)
            : [];
        $status = !empty($formErrorsList) ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        if ($request->headers->has('Turbo-Frame') && $request->headers->get('Turbo-Frame') === 'formation_form_frame') {
            return $this->render('formation/_new_form_frame.html.twig', [
                'form' => $form ? $form->createView() : null,
                'formTemplate' => $formTemplate,
                'form_errors_list' => $formErrorsList,
                'domaines' => $domaineRepository->findAll(),
            ], new Response(status: $status));
        }

        $typeDiplomeList = $typeDiplomeRepository->findAll();
        if(!$this->isGranted('ROLE_ADMIN')) {
            $typeDiplomeList = $typeDiplomeRepository->findBy(['classique' => 0]);
        }

        return $this->render('formation/new.html.twig', [
            'typeDiplomes' => $typeDiplomeList,
            'selectedTypeDiplome' => $selectedTypeDiplome,
            'formation' => $formation,
            'form' => $form ? $form->createView() : null,
            'formTemplate' => $formTemplate,
            'form_errors_list' => $formErrorsList,
            'domaines' => $domaineRepository->findAll(),
        ], new Response(status: $status));
    }

    #[Route('/edit/formation/{slug}', name: 'app_formation_edit_modal', methods: ['GET', 'POST'])]
    public function editModal(
        ProfilRepository $profilRepository,
        EventDispatcherInterface $eventDispatcher,
        EntityManagerInterface   $entityManager,
        MentionRepository        $mentionRepository,
        Request                  $request,
        FormationRepository      $formationRepository,
        TurboStreamResponseFactory $turboStream,
        #[MapEntity(mapping: ['slug' => 'slug'])]
        Formation                $formation
    ): Response {
        $isAdmin = $this->isGranted('ROLE_ADMIN');
        $canEditGenerique = $this->isGranted('ROLE_SAISIE_FORM_GENERIQUE_DIRECTION') && $formation->isClassique() === false;
        if(!$isAdmin && !$canEditGenerique) {
            throw $this->createAccessDeniedException();
        }

        if ($formation->getDomaine() === null && $formation->getMention()?->getDomaines()?->first() !== null) {
            $formation->setDomaine($formation->getMention()->getDomaines()->first());
        }

        $form = $this->createForm(FormationSesType::class, $formation, [
            'action' => $this->generateUrl('app_formation_edit_modal', ['slug' => $formation->getSlug()]),
            'is_admin' => $isAdmin
        ]);
        $form->handleRequest($request);

        $formErrorsList = [];
        if ($form->isSubmitted()) {
            if ($form->isValid()) {
                $formationSesData = $request->request->all('formation_ses');
                $mentionId = $formationSesData['mention'] ?? null;
                if ($mentionId !== null && $mentionId !== '') {
                    $mention = $mentionRepository->find($mentionId);
                    if ($mention !== null) {
                        $formation->setMention($mention);
                    }
                }

                $uow = $entityManager->getUnitOfWork();
                $uow->computeChangeSets();
                $changeSet = $uow->getEntityChangeSet($formation);

                if (isset($changeSet['responsableMention'])) {
                    $profil = $profilRepository->findOneBy(['code' => 'ROLE_RESP_FORMATION']);
                    if ($profil !== null) {
                        if ($changeSet['responsableMention'][0] !== null) {
                            $event = new AddCentreFormationEvent($formation, $changeSet['responsableMention'][0], $profil, $this->getCampagneCollecte());
                            $eventDispatcher->dispatch($event, AddCentreFormationEvent::REMOVE_CENTRE_FORMATION);
                        }

                        if ($changeSet['responsableMention'][1] !== null) {
                            $event = new AddCentreFormationEvent($formation, $changeSet['responsableMention'][1], $profil, $this->getCampagneCollecte());
                            $eventDispatcher->dispatch($event, AddCentreFormationEvent::ADD_CENTRE_FORMATION);
                        }
                    }
                }

                $formationRepository->save($formation, true);

                $this->addFlash('toast', [
                    'type' => 'success',
                    'text' => 'Les informations de la formation ont été mises à jour.',
                    'title' => 'Succès',
                ]);

                $referer = (string) $request->headers->get('referer', '');
                if (str_contains($referer, '/modifier')) {
                    $targetRoute = 'formation_v2_modifier';
                } elseif (str_contains($referer, '/voir') || str_contains($referer, '/formation/v2/')) {
                    $targetRoute = 'formation_v2_voir';
                } else {
                    $targetRoute = 'formation_v2_modifier';
                }

                return $this->redirectToRoute($targetRoute, ['slug' => $formation->getSlug()]);
            }

            $formErrorsList = $this->getFormErrorsList($form);
            $errorMessage = $this->getFormErrorsMessage($form);
            $this->addFlash('toast', [
                'type' => 'danger',
                'text' => $errorMessage,
                'title' => 'Formulaire incomplet ou invalide',
            ]);
            $this->addFlash('danger', $errorMessage);
        }

        $isTurbo = $request->getPreferredFormat() === 'turbo-stream'
            || str_contains((string) $request->headers->get('Accept', ''), 'text/vnd.turbo-stream.html')
            || $request->isXmlHttpRequest();

        if ($isTurbo) {
            return $turboStream->streamOpenModalFromTemplates(
                'Modifier la formation',
                $formation->getDisplayLong() ?: $formation->getDisplay(),
                'formation/_new_form.html.twig',
                [
                    'formation' => $formation,
                    'form' => $form->createView(),
                    'form_errors_list' => $formErrorsList,
                    'is_modal' => true,
                ],
                '_ui/_footer_submit_cancel.html.twig',
                [
                    'submitLabel' => 'Enregistrer',
                ],
                $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK
            );
        }

        return $this->render('formation/edit.html.twig', [
            'formation' => $formation,
            'form' => $form->createView(),
            'form_errors_list' => $formErrorsList,
            'is_modal' => false,
        ], new Response(status: $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * Extrait le détail des erreurs et champs obligatoires manquants d'un formulaire.
     *
     * @return array{missing: list<string>, invalid: list<string>, all: list<string>}
     */
    private function getFormErrorsDetails(FormInterface $form): array
    {
        $missing = [];
        $invalid = [];
        $all = [];

        foreach ($form->getErrors(true) as $error) {
            $origin = $error->getOrigin();
            $fieldName = $origin ? $origin->getName() : '';
            $fieldLabel = null;

            if ($origin !== null) {
                $labelOption = $origin->getConfig()->getOption('label');
                if (is_string($labelOption) && trim($labelOption) !== '') {
                    $fieldLabel = trim($labelOption);
                } else {
                    $fieldLabel = match ($fieldName) {
                        'typeDiplome' => 'Type de diplôme',
                        'domaine' => 'Domaine',
                        'composantePorteuse' => 'Composante',
                        'mention', 'mentionExistante' => 'Mention',
                        'responsableMention' => 'Responsable de la mention',
                        'coResponsable', 'coResponsableMention' => 'Co-responsable de la mention',
                        'codeMentionApogee' => 'Code mention Apogée',
                        'niveauEntree' => 'Niveau d\'entrée',
                        'niveauSortie' => 'Niveau de sortie',
                        'codeRNCP' => 'Code RNCP',
                        'inRncp' => 'Inscription RNCP',
                        'classique' => 'Formation classique / accréditée',
                        default => $fieldName !== '' ? ucfirst($fieldName) : 'Formulaire',
                    };
                }
            }

            $message = $error->getMessage();

            $emptyMessages = [
                'Cette valeur ne doit pas être vide.',
                'Cette valeur ne doit pas être nulle.',
                'This value should not be blank.',
                'This value should not be null.',
            ];

            if (in_array($message, $emptyMessages, true)) {
                $label = $fieldLabel ?? $fieldName;
                $missing[] = $label;
                $all[] = sprintf('%s : Ce champ est obligatoire.', $label);
            } else {
                $item = $fieldLabel !== null ? sprintf('%s : %s', $fieldLabel, $message) : $message;
                $invalid[] = $item;
                $all[] = $item;
            }
        }

        return [
            'missing' => array_values(array_unique($missing)),
            'invalid' => array_values(array_unique($invalid)),
            'all' => array_values(array_unique($all)),
        ];
    }

    /**
     * @return list<string>
     */
    private function getFormErrorsList(FormInterface $form): array
    {
        return $this->getFormErrorsDetails($form)['all'];
    }

    /**
     * Génère un message clair et détaillé indiquant les champs manquants ou invalides.
     */
    private function getFormErrorsMessage(FormInterface $form): string
    {
        $details = $this->getFormErrorsDetails($form);
        $missing = $details['missing'];
        $invalid = $details['invalid'];

        if (empty($missing) && empty($invalid)) {
            return 'Le formulaire contient des erreurs. Veuillez vérifier les champs saisis.';
        }

        $parts = [];
        if (!empty($missing)) {
            $parts[] = sprintf(
                'Champ%s obligatoire%s manquant%s : %s',
                count($missing) > 1 ? 's' : '',
                count($missing) > 1 ? 's' : '',
                count($missing) > 1 ? 's' : '',
                implode(', ', $missing)
            );
        }

        if (!empty($invalid)) {
            $parts[] = sprintf(
                'Autre%s erreur%s : %s',
                count($invalid) > 1 ? 's' : '',
                count($invalid) > 1 ? 's' : '',
                implode(' ; ', $invalid)
            );
        }

        return implode(' — ', $parts);
    }

    #[Route('/api', name: 'app_formation_api', methods: ['GET'])]
    public function api(
        MentionRepository       $mentionRepository,
        DomaineRepository       $domaineRepository,
        AccreditationRepository $accreditationRepository,
        Request                 $request
    ): Response {
        $domaineId = $request->query->get('domaine');
        $domaine = $domaineId !== null && $domaineId !== '' ? $domaineRepository->find($domaineId) : null;

        $accreditationId = $request->query->get('accreditation');
        $accreditation = $accreditationId !== null && $accreditationId !== ''
            ? $accreditationRepository->find($accreditationId)
            : $accreditationRepository->findActive();

        return $this->json([
            'mentions' => $mentionRepository->findByDomaineAndAccreditationArray($domaine, $accreditation),
            'selectedMention' => $request->query->get('mention'),
        ]);
    }

    // #[Route('/{slug}', name: 'app_formation_show', methods: ['GET'])]
    // #[Breadcrumb(menuKey: 'offre.detail_mentions')]
    // public function show(
    //     #[MapEntity(mapping: ['slug' => 'slug'])]
    //     Formation           $formation,
    //     VersioningParcours  $versioningParcours,
    //     VersioningFormation $versioningFormation,
    //     BreadcrumbService   $breadcrumb
    // ): Response {
    //     $breadcrumb->add($formation->getDisplay());
    //     $typeDiplome = $formation->getTypeDiplome();

    //     if ($typeDiplome === null) {
    //         throw new Exception('Type de diplôme non trouvé');
    //     }

    //     $typeD = $this->typeDiplomeResolver->fromTypeDiplome($typeDiplome);
    //     $hasLastVersion = false;
    //     /**
    //      * VERSIONING PARCOURS PAR DÉFAUT
    //      */
    //     $cssDiff = DiffHelper::getStyleSheet();
    //     if ($formation->isHasParcours() === false && count($formation->getParcours()) === 1) {
    //         $textDifferencesParcours = $versioningParcours->getDifferencesBetweenParcoursAndLastVersion($formation->getParcours()[0]);
    //         $textDifferencesParcoursCampagne = $versioningParcours->getDifferencesBetweenParcoursAndLastVersion($formation->getParcours()[0], true);
    //         $hasLastVersion = $versioningParcours->hasLastVersion($formation->getParcours()[0]);
    //     }

    //     /**
    //      * VERSIONING FORMATION
    //      */
    //     $formationStringDifferences = $versioningFormation->getDifferencesBetweenFormationAndLastVersion($formation);
    //     $formationCampagneStringDifferences = $versioningFormation->getDifferencesBetweenFormationAndLastVersion($formation, true);

    //     //Si l'utilisateur peut voir les différences
    //     $canSeeDifferences = $this->isGranted('RELATED_TO_PARCOURS', $formation);

    //     // Afficher les comparaisons directement
    //     $request = Request::createFromGlobals();
    //     $displayComparaison = $request->query->get('optionDisplay', 'false');

    //     return $this->render('formation/show.html.twig', [
    //         'formation' => $formation,
    //         'typeDiplome' => $typeDiplome,
    //         'typeD' => $typeD,
    //         'cssDiff' => $cssDiff,
    //         'stringDifferencesParcoursDefautCampagne' => $textDifferencesParcoursCampagne ?? [],
    //         'stringDifferencesParcoursDefaut' => $textDifferencesParcours ?? [],
    //         'stringDifferencesFormation' => $formationStringDifferences,
    //         'stringDifferencesFormationCampagne' => $formationCampagneStringDifferences,
    //         'versioningParcours' => $versioningParcours,
    //         'hasLastVersion' => $hasLastVersion,
    //         'displayComparaison' => $displayComparaison,
    //         'canSeeDifferences' => $canSeeDifferences
    //     ]);
    // }

    // #[Route('/{slug}/edit', name: 'app_formation_edit', methods: ['GET', 'POST'])]
    // public function edit(
    //     VersioningParcours $versioningParcours,
    //     ParcoursState       $parcoursState,
    //     FormationState      $formationState,
    //     Request             $request,
    //     #[MapEntity(mapping: ['slug' => 'slug'])]
    //     Formation           $formation,
    // ): Response {

    //     if (
    //         !(
    //             $this->isGranted('EDIT', ['route' => 'app_formation', 'subject' => $formation]) ||
    //             $this->isGranted('EDIT', ['route' => 'app_composante', 'subject' => $formation]) ||
    //             $this->isGranted('EDIT', ['route' => 'app_etablissement', 'subject' => $formation]) ||
    //             $this->isGranted('ROLE_ADMIN')
    //         )
    //         || !Access::isOuvert($formation)
    //     ) {
    //         if ($formation->isHasParcours() === false && count($formation->getParcours()) === 1) {
    //             if (!$this->isGranted(
    //                 'EDIT',
    //                 [
    //                     'route' => 'app_parcours',
    //                     'subject' => $formation->getParcours()->first(),
    //                 ]
    //             )) {
    //                 return $this->redirectToRoute('app_formation_show', ['slug' => $formation->getSlug()]);
    //             }
    //         } else {
    //             return $this->redirectToRoute('app_formation_show', ['slug' => $formation->getSlug()]);
    //         }
    //     }

    //     $formationState->setFormation($formation);
    //     $typeD = $this->typeDiplomeResolver->fromTypeDiplome($formation->getTypeDiplome());
    //     if ($formation->getParcours()->first() !== false) {
    //         $parcoursState->setParcours($formation->getParcours()->first());
    //     }

    //     if ($formation->isHasParcours() === false && count($formation->getParcours()) === 1) {
    //         $hasLastVersion = $versioningParcours->hasLastVersion($formation->getParcours()[0]);
    //         $dpeParcours = GetDpeParcours::getFromParcours($formation->getParcours()[0]);
    //     }

    //     return $this->render('formation/edit.html.twig', [
    //         'formation' => $formation,
    //         'selectedStep' => $request->query->get('step', 1),
    //         'typeDiplome' => $formation->getTypeDiplome(),
    //         'parcoursState' => $parcoursState,
    //         'formationState' => $formationState,
    //         'typeD' => $typeD,
    //         'dpeParcours' => $dpeParcours ?? null,
    //         'hasLastVersion' => $hasLastVersion ?? null
    //     ]);
    // }

    #[Route('/supprimer/{id}', name: 'app_formation_delete', methods: ['GET', 'DELETE'])]
    #[Route('/{id}', methods: ['GET', 'DELETE'])]
    public function delete(
        Formation $formation,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->redirectToRoute('formation_v2_supprimer', ['formation' => $formation->getId()]);
    }

    #[Route('/{slug}/maquette_iframe', name: 'app_formation_maquette_iframe')]
    public function getFormationMaquetteIframe(#[MapEntity(mapping: ['slug' => 'slug'])] Formation $formation, TypeDiplomeResolver $typeDiplomeResolver): Response
    {
        $listeParcours = [];

        foreach ($formation->getParcours() as $parcours) {
            $typeD = $typeDiplomeResolver->fromParcours($parcours);
            $listeParcours[] = $typeD->calcul($parcours);
        }

        return $this->render('formation/maquette_iframe.html.twig', [
            'listeParcours' => $listeParcours
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/mention/list', name: 'app_formation_liste_id')]
    public function getParcoursListForFormations(
        EntityManagerInterface $entityManager
    ) : Response {

        $formations = $entityManager->getRepository(Formation::class)->findBy(['dpe' => 1]);

        return $this->render("formation/parcours_list_with_id.html.twig", [
            'formations' => $formations
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{slug}/versioning/save', name: "app_formation_versioning_save")]
    public function saveFormationIntoJson(
        #[MapEntity(mapping: ['slug' => 'slug'])]
        Formation $formation,
        VersioningFormation $versioningFormationService,
        Filesystem $filesystem
    ): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $utilisateur = $this->getUser();
        $now = new DateTimeImmutable();
        $dateHeure = $now->format('d-m-Y_H-i-s');
        try {
            $versioningFormationService->saveVersionOfFormation($formation, $now, true);
            // Log
            $userDisplay = $utilisateur instanceof User ? "{$utilisateur->getPrenom()} {$utilisateur->getNom()} - ID : {$utilisateur->getUserIdentifier()}" : 'Anonyme';
            $successMessage = "[{$dateHeure}] La formation a bien été sauvegardée ({$formation->getSlug()})"
            . "\nUtilisateur : {$userDisplay}\n";
            $filesystem->appendToFile(__DIR__ . "/../../versioning_json/success_log/save_formation_success.log", $successMessage);

            $this->addFlashBag('success', 'La formation a bien été sauvegardée.');
            return $this->redirectToRoute('formation_v2_voir', ['slug' => $formation->getSlug()]);
        } catch (Exception $e) {
            $userDisplay = $utilisateur instanceof User ? "{$utilisateur->getPrenom()} {$utilisateur->getNom()} - ID : {$utilisateur->getUserIdentifier()}" : 'Anonyme';
            $errorMessage = "[{$dateHeure}] Le versioning de la formation a rencontré une erreur."
                . "\nUtilisateur : {$userDisplay}"
                ."\nMessage : {$e->getMessage()}\n";
            $filesystem->appendToFile(__DIR__ . "/../../versioning_json/error_log/save_formation_error.log", $errorMessage);

            $this->addFlashBag('error', 'Une erreur est survenue lors de la sauvegarde.');
            return $this->redirectToRoute('formation_v2_voir', ['slug' => $formation->getSlug()]);
        }
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/versioning/view', name: 'app_formation_versioning_view')]
    public function viewFormationVersion(
        FormationVersioning $versionFormation,
        VersioningFormation $versionFormationService,
        VersioningParcours $versionParcoursService,
        Filesystem $filesystem,
        EntityManagerInterface $entityManager
    ): \Symfony\Component\HttpFoundation\RedirectResponse|Response
    {
        try {
            $formation = $versionFormationService->loadFormationFromVersion($versionFormation);
            $typeD = $this->typeDiplomeResolver->fromTypeDiplome($versionFormation->getFormation()?->getTypeDiplome());
            $dateHeureVersion = $versionFormation->getVersionTimestamp()?->format('d/m/Y à H:i');

            $parcoursVersionArray = [];
            foreach ($versionFormation->getFormation()->getParcours() as $p) {
                $lastVersion = $entityManager->getRepository(ParcoursVersioning::class)->findLastVersion($p);
                if (count($lastVersion) > 0) {
                    $parcoursVersionArray[] = $lastVersion[0];
                }
            }

            $parcoursVersionArray = array_map(
                fn ($version) => $versionParcoursService->loadParcoursFromVersion($version),
                $parcoursVersionArray
            );

            return $this->render('formation/show.versioning.html.twig', [
                'typeD' => $typeD,
                'typeDiplome' => $versionFormation->getFormation()->getTypeDiplome(),
                'formation' => $formation,
                'isVersioningView' => true,
                'parcoursVersionArray' => $parcoursVersionArray,
                'dateHeureVersion' => $dateHeureVersion,
                // 'isBut' => $versionFormation->getFormation()->getTypeDiplome()->getLibelleCourt() === "BUT"
            ]);

        } catch (Exception $e) {
            $now = new DateTime();
            $dateHeure = $now->format('d-m-Y_H-i-s');
            $errorMessage = "[{$dateHeure}] La visualisation de version de la formation a rencontré une erreur."
                . "\nFormation : {$versionFormation->getFormation()->getDisplayLong()} - ID : {$versionFormation->getFormation()->getId()}"
                . "\nMessage : {$e->getMessage()}\n";
            $filesystem->appendToFile(__DIR__ . "/../../versioning_json/error_log/view_formation_error.log", $errorMessage);

            $this->addFlashBag('error', 'Une erreur est survenue lors de la visualisation');
            return $this->redirectToRoute('formation_v2_voir', ['slug' => $versionFormation->getFormation()->getSlug()]);
        }
    }

}
