<?php

namespace App\Controller;

use App\Classes\JsonReponse;
use App\Classes\MyGotenbergPdf;
use App\Classes\Process\ChangeRfProcess;
use App\Classes\ValidationProcessChangeRf;
use App\DataTable\ConseilDocumentsChangeRfDataTable;
use App\DTO\ChangeRf;
use App\Entity\Formation;
use App\Enums\EtatChangeRfEnum;
use App\Enums\TypeRfEnum;
use App\Exception\FileUploadException;
use App\Form\CfvuExportDateType;
use App\Form\ChangeRfFormationType;
use App\Repository\ChangeRfRepository;
use App\Repository\ComposanteRepository;
use App\Repository\UserRepository;
use App\Service\DataTableBuilder;
use App\Service\Offre\RemplissageSuspension;
use App\Service\SecureUploadService;
use App\Utils\Tools;
use App\Utils\TurboStreamResponseFactory;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Workflow\WorkflowInterface;
use App\DTO\TranslatableKey;
use Dannebicque\WorkflowOperationsBundle\Exception\OperationNotExecutableException;
use Dannebicque\WorkflowOperationsBundle\Operation\OperationContextNormalizer;
use Dannebicque\WorkflowOperationsBundle\Operation\OperationFormResolver;
use Dannebicque\WorkflowOperationsBundle\Operation\WorkflowOperationExecutor;
use Dannebicque\WorkflowOperationsBundle\Operation\WorkflowOperationInspector;

class FormationResponsableController extends BaseController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WorkflowInterface $changeRfWorkflow,
        private readonly ValidationProcessChangeRf $validationProcess,
        private readonly ChangeRfProcess $changeRfProcess,
        private readonly SecureUploadService $secureUploadService,
        private readonly WorkflowOperationExecutor $operationExecutor,
        private readonly WorkflowOperationInspector $operationInspector,
        private readonly OperationContextNormalizer $operationContextNormalizer,
        private readonly OperationFormResolver $operationFormResolver,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/formation/change-responsable/ajout/{formation}', name: 'app_formation_change_rf')]
    public function index(
        TurboStreamResponseFactory $turboStream,
        ChangeRfRepository $changeRfRepository,
        Formation $formation,
        Request        $request,
        UserRepository $userRepository
    ): Response {
        $changeRf = new ChangeRf();

        if ($request->isMethod('GET')) {
            $userId = $request->query->get('user');
            if ($userId !== null && $userId !== '') {
                $targetUser = $userRepository->find($userId);
                if ($targetUser !== null) {
                    $changeRf->setUser($targetUser);
                }
            }

            $typeRfParam = $request->query->get('typeRf');
            if (is_string($typeRfParam) && $typeRfParam !== '') {
                $typeRfEnum = TypeRfEnum::tryFrom($typeRfParam);
                if ($typeRfEnum !== null) {
                    $changeRf->setTypeRf($typeRfEnum);
                }
            }

            if ($changeRf->getDatePriseFonction() === null) {
                $changeRf->setDatePriseFonction(new DateTime());
            }
        }

        $form = $this->createForm(ChangeRfFormationType::class, $changeRf, [
            'action' => $this->generateUrl(
                'app_formation_change_rf',
                ['formation' => $formation->getId()]
            ),
            'method' => 'POST',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if ($form->isValid()) {
                $datas = $form->getData();
                if ($datas->getDatePriseFonction() === null) {
                    return $turboStream->stream('formation_v2/change_rf/validation_errors.stream.html.twig', [
                        'title' => 'Enregistrement impossible',
                        'errors' => ['La date de prise de fonction est obligatoire pour valider la demande.'],
                    ], Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                $user = $datas->getUser();
                $commentaire = $datas->getCommentaire();

                if ($datas->getTypeRf() === TypeRfEnum::RF) {
                    $oldResp = $formation->getResponsableMention();
                } else {
                    $oldResp = $formation->getCoResponsable();
                }

                $exist = $changeRfRepository->findBy([
                    'formation' => $formation,
                    'campagneCollecte' => $this->getCampagneCollecte(),
                    'nouveauResponsable' => $user,
                    'typeRf' => $datas->getTypeRf(),
                    'ancienResponsable' => $oldResp
                ]);

                if (count($exist) !== 0) {
                    return $turboStream->stream('formation_v2/change_rf/validation_errors.stream.html.twig', [
                        'title' => 'Demande déjà existante',
                        'errors' => ['Une demande de changement de responsable de formation existe déjà pour ce (co-)responsable, cette formation et ce type de (co-)responsable.'],
                    ], Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                try {
                    $newRf = new \App\Entity\ChangeRf();
                    $newRf->setCampagneCollecte($this->getCampagneCollecte());
                    $formation->addChangeRf($newRf);
                    $newRf->setNouveauResponsable($user);
                    $newRf->setTypeRf($datas->getTypeRf());
                    $newRf->setDatePriseFonction($datas->getDatePriseFonction());
                    $newRf->setCommentaire($commentaire);
                    $newRf->setDateDemande(new DateTime());
                    // Une nouvelle demande est immédiatement soumise au conseil.
                    $newRf->setEtatDemande(['soumis_conseil' => 1]);
                    $newRf->setAncienResponsable($oldResp);

                    RemplissageSuspension::sansRecalcul(function () use ($newRf): void {
                        $this->entityManager->persist($newRf);
                        $this->entityManager->flush();
                    });
                } catch (\Throwable $exception) {
                    $this->logger->error('Erreur lors de l’enregistrement de la demande de changement de responsable.', [
                        'formation' => $formation->getId(),
                        'exception' => $exception,
                    ]);

                    return $turboStream->stream('formation_v2/change_rf/validation_errors.stream.html.twig', [
                        'title' => 'Erreur serveur',
                        'errors' => ['Une erreur inattendue est survenue lors de l’enregistrement : ' . $exception->getMessage()],
                    ], Response::HTTP_INTERNAL_SERVER_ERROR);
                }

                // Message de toast
                $anneeLibelle = $newRf->getAnneeUniversitaireLibelle();
                $toastMessage = sprintf(
                    'Le changement de (co-)responsable de formation a bien été enregistré pour l’année universitaire %s.',
                    $anneeLibelle ?? 'concernée'
                );

                return $turboStream->stream('formation_v2/change_rf/success.stream.html.twig', [
                    'toastMessage' => $toastMessage,
                    'formation' => $formation,
                ]);
            }

            $errors = [];
            foreach ($form->getErrors(true) as $error) {
                $errors[] = $error->getMessage();
            }
            if ($errors !== []) {
                return $turboStream->stream('formation_v2/change_rf/validation_errors.stream.html.twig', [
                    'title' => sprintf('Enregistrement impossible : %d point%s à corriger', count($errors), count($errors) > 1 ? 's' : ''),
                    'errors' => $errors,
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        $demandesEnCours = [];
        foreach ($changeRfRepository->findBy(['formation' => $formation], ['dateDemande' => 'DESC']) as $demande) {
            $marking = $this->changeRfWorkflow->getMarking($demande);
            if (!$marking->has('effectuee')) {
                $places = array_keys($marking->getPlaces());
                $demandesEnCours[] = [
                    'demande' => $demande,
                    'place' => $places[0] ?? 'soumis_conseil',
                ];
            }
        }

        return $turboStream->streamOpenModalFromTemplates(
            new TranslatableKey('formation.change_rf.title', [], 'form'),
            'Dans : formation ' . $formation->getDisplay(),
            'formation_v2/change_rf/_demande.html.twig',
            [
                'form' => $form->createView(),
                'formation' => $formation,
                'demandesEnCours' => $demandesEnCours,
            ],
            '_ui/_footer_submit_cancel.html.twig',
            [
                'submitLabel' => 'Valider la demande',
            ]
        );
    }


    #[Route('/formation/change-responsable/suppression/{demande}', name: 'app_formation_change_rf_suppression', methods:['POST', 'DELETE'])]
    public function suppressionDemande(
        \App\Entity\ChangeRf $demande,
        TurboStreamResponseFactory $turboStream,
    ): Response {
        $formation = $demande->getFormation();

        RemplissageSuspension::sansRecalcul(function () use ($demande): void {
            $this->entityManager->remove($demande);
            $this->entityManager->flush();
        });

        if ($this->isTurboFrameRequest()) {
            return $turboStream->stream('formation_v2/change_rf/success.stream.html.twig', [
                'toastMessage' => 'La demande de changement de (co-)responsable de formation a bien été supprimée.',
                'formation' => $formation,
            ]);
        }

        $this->addFlashBag('success', 'La demande de changement de (co-)responsable de formation a bien été supprimée.');

        return $this->redirectToRoute('formation_v2_voir', [
            'slug'=> $formation?->getSlug()
        ]);
    }

    #[Route('/formation/change-responsable/liste', name: 'app_formation_responsable_liste', methods: ['GET', 'POST'])]
    public function listeDemande(
        Request $request,
        DataTableBuilder $builder,
        ConseilDocumentsChangeRfDataTable $documentsTable,
    ): Response {
        $tab = (string) $request->query->get('tab', 'demandes');
        if (!in_array($tab, ['demandes', 'documents'], true)) {
            $tab = 'demandes';
        }

        $campagneCollecte = $this->getCampagneCollecte();

        $table = null;
        if ($tab === 'demandes') {
            $builder
                ->addBaseWhere('IDENTITY(e.campagneCollecte) = :campagneCollecteId')
                ->addBaseParameter('campagneCollecteId', $campagneCollecte->getId());

            $table = $builder
                ->setEntity(\App\Entity\ChangeRf::class)
                ->setPerPage(20)
                ->setDefaultSort('dateDemande', 'desc')
                ->addBaseWhere('JSON_CONTAINS(e.etatDemande, :etatDemande) = 1')
                ->addBaseParameter('etatDemande', json_encode([EtatChangeRfEnum::soumis_cfvu->value => 1]))
                ->addColumn('formation.composantePorteuse.libelle', [
                    'label' => 'Composante',
                    'sortable' => true,
                    'filterable' => true,
                    'searchable' => false,
                    'sort_expression' => 'composantePorteuse_1.libelle',
                    'filter_expression' => 'composantePorteuse_1.libelle',
                ])
                ->addColumn('formation.id', [
                    'label' => 'Formation',
                    'sortable' => false,
                    'filterable' => false,
                    'searchable' => false,
                    'template' => 'formation_responsable/_datatable_formation.html.twig',
                    'class' => 'min-w-[18rem]',
                ])
                ->addColumn('typeRf', [
                    'label' => 'CO-RF / RF',
                    'sortable' => true,
                    'filterable' => true,
                    'searchable' => false,
                    'type' => 'select',
                    'choices' => [
                        TypeRfEnum::RF->value => 'Responsable',
                        TypeRfEnum::CORF->value => 'Co-responsable',
                    ],
                    'template' => 'formation_responsable/_datatable_type_rf.html.twig',
                ])
                ->addColumn('ancienResponsable.display', [
                    'label' => 'Ancien Co/RF',
                    'sortable' => true,
                    'filterable' => true,
                    'searchable' => true,
                ])
                ->addColumn('nouveauResponsable.display', [
                    'label' => 'Nouveau Co/RF',
                    'sortable' => true,
                    'filterable' => true,
                    'searchable' => true,
                ])
                ->addColumn('dateDemande', [
                    'label' => 'Date demande',
                    'sortable' => true,
                    'filterable' => true,
                    'searchable' => false,
                    'type' => 'date',
                    'format' => 'date',
                ])
                ->build();
        }

        return $this->render('formation_responsable/liste.html.twig', [
            'tab' => $tab,
            'table' => $table,
            'documentsTable' => $documentsTable,
        ]);
    }

    #[Route('/formation/change-responsable/export', name: 'app_formation_responsable_liste_export')]
    public function listeDemandeExport(
        Request $request,
        MyGotenbergPdf $myGotenbergPdf,
        ChangeRfRepository $changeRfRepository,
        ComposanteRepository $composanteRepository,
        TurboStreamResponseFactory $turboStream,
    ): Response {
        if ($request->query->has('composante')) {
            $composanteId = $request->query->get('composante');
            $composantes = $composanteRepository->findBy(['id' => $composanteId]);
        } elseif ($this->isGranted('ROLE_ADMIN')) {
            $composantes = $composanteRepository->findAll();
        } else {
            throw new AccessDeniedException("Vous n'avez pas les droits pour accéder à cette page.");
        }

        $form = $this->createForm(CfvuExportDateType::class, null, [
            'action' => $this->generateUrl('app_formation_responsable_liste_export'),
            'method' => 'GET',
        ]);

        if ($this->isTurboFrameRequest() && '1' !== $request->query->get('download')) {
            return $turboStream->streamOpenModalFromTemplates(
                new TranslatableKey('export.modal_cfvu_date.title', [], 'modal'),
                new TranslatableKey('export.modal_cfvu_date.subtitle_change_rf', [], 'modal'),
                'export/_modal_cfvu_date.html.twig',
                [
                    'form' => $form->createView(),
                    'downloadMode' => true,
                    'composanteId' => $request->query->get('composante'),
                ],
                '_ui/_footer_submit_cancel.html.twig',
                [
                    'submitLabel' => 'export.modal_cfvu_date.submit_download',
                ],
            );
        }

        $form->handleRequest($request);
        $dateCfvu = $form->isSubmitted() ? $form->get('dateCfvu')->getData() : null;
        if (!$dateCfvu instanceof \DateTimeInterface && $request->query->has('dateCfvu')) {
            $dateCfvu = Tools::convertDate($request->query->getString('dateCfvu'));
        }
        $dateCfvu ??= $this->getCampagneCollecte()->getDateCfvu();

        $demandes = $changeRfRepository->findByTypeValidation(EtatChangeRfEnum::soumis_cfvu->value, $this->getCampagneCollecte());

        $tDemandes = [];
        foreach ($composantes as $composante) {
            $tDemandes[$composante->getId()] = [];
        }

        foreach ($demandes as $demande) {
            $formation = $demande->getFormation();
            if ($formation === null || $formation->getComposantePorteuse() === null) {
                continue;
            }

            $composanteId = $formation->getComposantePorteuse()->getId();
            $formationId = $formation->getId();

            $tDemandes[$composanteId][$formationId]['formation'] = $formation;
            $tDemandes[$composanteId][$formationId]['demandes'][] = $demande;
        }

        return $myGotenbergPdf->render('pdf/formation_responsable_liste.html.twig', [
            'titre' => 'Demandes de modification de responsable de formation',
            'demandes' => $tDemandes,
            'dateCfvu' => $dateCfvu,
            'composantes' => $composantes,
            'dpe' => $this->getCampagneCollecte()
        ], 'synthese_changement_rf_'.(new DateTime())->format('d-m-Y_H-i-s'));
    }

    #[Route('/formation/change-responsable/validation-demande/valider/{transition}/{etape}/{demande}',
        name: 'app_validation_change_rf_valider'
    )]
    public function validationChangeRf(
        Request $request,
        string $transition,
        string $etape,
        \App\Entity\ChangeRf $demande,
        TurboStreamResponseFactory $turboStream,
    ): Response {

        $inspection = $this->operationInspector->inspect($this->changeRfWorkflow, $demande, $transition);
        if (!$inspection->canExecute()) {
            return $this->operationErrorResponse(
                $turboStream,
                'Cette opération n’est plus disponible ou vous n’êtes pas autorisé à l’exécuter.',
            );
        }

        $meta = $this->validationProcess->getMetaFromTransition($transition);
        $process = $this->validationProcess->getEtape($etape);
        $processData = $this->changeRfProcess->etatChangeRf($demande, $process);

        $form = $this->createForm($this->operationFormResolver->resolveRequired($meta)->type, null, [
            'meta' => $meta,
            'transition' => $transition,
            'process' => $process,
            'processData' => $processData,
            'action' => $this->generateUrl('app_validation_change_rf_valider', [
                'transition' => $transition,
                'etape' => $etape,
                'demande' => $demande->getId(),
            ]),
            'method' => 'POST',
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array<string, mixed> $formData */
            $formData = (array) $form->getData();
            $fileName = '';
            $originalFileName = null;
            $uploadedFile = $form->has('file') ? $form->get('file')->getData() : null;
            if ($uploadedFile !== null) {
                try {
                    $upload = $this->secureUploadService->upload($uploadedFile, 'conseils');
                } catch (FileUploadException $exception) {
                    return JsonReponse::error($exception->getPublicMessage());
                }

                $fileName = $upload->getStoredFilename();
                $originalFileName = $upload->getOriginalFilename();
            }
            unset($formData['file']);

            $user = $this->getUser();
            if (!$user instanceof UserInterface) {
                throw new AccessDeniedException('Un utilisateur authentifié est requis.');
            }

            $previousPlace = array_key_first($this->changeRfWorkflow->getMarking($demande)->getPlaces());

            try {
                RemplissageSuspension::sansRecalcul(function () use (
                    $demande,
                    $transition,
                    $user,
                    $formData,
                    $previousPlace,
                    $fileName,
                    $originalFileName,
                ): void {
                    $this->operationExecutor->execute(
                        $this->changeRfWorkflow,
                        $demande,
                        $transition,
                        $this->operationContextNormalizer->normalize(
                            workflow: $this->changeRfWorkflow,
                            transitionName: $transition,
                            actor: $user,
                            input: $formData,
                        )->withRuntime([
                            'previous_place' => (string)$previousPlace,
                            'file_name' => $fileName,
                            'original_file_name' => $originalFileName,
                        ]),
                    );
                });
            } catch (OperationNotExecutableException) {
                return $this->operationErrorResponse($turboStream, 'Cette opération n’est plus disponible ou vous n’êtes pas autorisé à l’exécuter.');
            } catch (\Throwable $exception) {
                $this->logger->error('Échec de l’opération changeRf.', [
                    'transition' => $transition,
                    'demande' => $demande->getId(),
                    'exception' => $exception,
                ]);

                return $this->operationErrorResponse($turboStream, 'La transition n’a pas pu être appliquée : '.$exception->getMessage());
            }

            $anneeLibelle = $demande->getAnneeUniversitaireLibelle();
            $message = sprintf(
                'La demande a bien été validée (prise d’effet : année universitaire %s).',
                $anneeLibelle ?? 'concernée'
            );

            if ($this->isTurboFrameRequest()) {
                return $turboStream->stream('formation_v2/change_rf/success.stream.html.twig', [
                    'toastMessage' => $message,
                    'formation' => $demande->getFormation(),
                ]);
            }

            return JsonReponse::success($message);

        }

        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
        if ($form->isSubmitted()) {
            $this->logger->warning('Formulaire de validation ChangeRf invalide.', [
                'transition' => $transition,
                'demande' => $demande->getId(),
                'errors' => (string) $form->getErrors(true, false),
            ]);
        }

        return $turboStream->streamOpenModalFromTemplates(
            new TranslatableKey('validation.changeRf.valider.title'),
            new TranslatableKey('validation.changeRf.valider.subtitle'),
            'formation_responsable/_valide.html.twig',
            [
                'demande' => $demande,
                'process' => $process,
                'etape' => $etape,
                'processData' => $processData,
                'meta' => $meta,
                'transition' => $transition,
                'form' => $form->createView(),
            ],
            '_ui/_footer_submit_cancel.html.twig',
            [
            ],
            $status,
        );
    }

    #[Route(
        '/formation/change-responsable/validation-demande/reserver/{transition}/{etape}/{demande}',
        name: 'app_validation_change_rf_reserver'
    )]
    public function reserverChangeRf(
        Request $request,
        string $transition,
        string $etape,
        \App\Entity\ChangeRf $demande,
        TurboStreamResponseFactory $turboStream,
    ): Response {
        $inspection = $this->operationInspector->inspect($this->changeRfWorkflow, $demande, $transition);
        if (!$inspection->canExecute()) {
            return $this->operationErrorResponse($turboStream, 'Cette opération n’est plus disponible ou vous n’êtes pas autorisé à l’exécuter.');
        }

        $meta = $this->validationProcess->getMetaFromTransition($transition);
        $process = $this->validationProcess->getEtape($etape);
        $processData = $this->changeRfProcess->etatChangeRf($demande, $process);
        $form = $this->createForm($this->operationFormResolver->resolveRequired($meta)->type, null, [
            'meta' => $meta,
            'transition' => $transition,
            'process' => $process,
            'processData' => $processData,
            'action' => $this->generateUrl('app_validation_change_rf_reserver', [
                'transition' => $transition,
                'etape' => $etape,
                'demande' => $demande->getId(),
            ]),
            'method' => 'POST',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user = $this->getUser();
            if (!$user instanceof UserInterface) {
                throw new AccessDeniedException('Un utilisateur authentifié est requis.');
            }

            $formData = (array) $form->getData();
            $previousPlace = array_key_first($this->changeRfWorkflow->getMarking($demande)->getPlaces());

            try {
                RemplissageSuspension::sansRecalcul(function () use (
                    $demande,
                    $transition,
                    $user,
                    $formData,
                    $previousPlace,
                ): void {
                    $context = $this->operationContextNormalizer->normalize(
                        workflow: $this->changeRfWorkflow,
                        transitionName: $transition,
                        actor: $user,
                        input: $formData,
                    )->withRuntime(['previous_place' => (string)$previousPlace]);
                    $this->operationExecutor->execute($this->changeRfWorkflow, $demande, $transition, $context);
                });
            } catch (OperationNotExecutableException) {
                return $this->operationErrorResponse($turboStream, 'Cette opération n’est plus disponible ou vous n’êtes pas autorisé à l’exécuter.');
            } catch (\Throwable $exception) {
                $this->logger->error('Échec de l’opération changeRf.', [
                    'transition' => $transition,
                    'demande' => $demande->getId(),
                    'exception' => $exception,
                ]);

                return $this->operationErrorResponse($turboStream, 'La transition n’a pas pu être appliquée : '.$exception->getMessage());
            }

            return $turboStream->stream('formation_v2/change_rf/success.stream.html.twig', [
                'toastMessage' => 'La demande a bien été réservée.',
                'formation' => $demande->getFormation(),
            ]);
        }

        return $turboStream->streamOpenModalFromTemplates(
            'Émettre une réserve',
            null !== $demande->getFormation() ? 'Dans : formation '.$demande->getFormation()->getDisplay() : null,
            'formation_responsable/_valide.html.twig',
            [
                'demande' => $demande,
                'process' => $process,
                'etape' => $etape,
                'processData' => $processData,
                'meta' => $meta,
                'transition' => $transition,
                'form' => $form->createView(),
            ],
            '_ui/_footer_submit_cancel.html.twig',
            [],
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }

    private function operationErrorResponse(TurboStreamResponseFactory $turboStream, string $message): Response
    {
        return $turboStream->streamOpenModalFromTemplates(
            'Opération impossible',
            null,
            'formation_responsable/_operation_error.html.twig',
            ['message' => $message],
            '_ui/_footer_cancel.html.twig',
            [],
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
