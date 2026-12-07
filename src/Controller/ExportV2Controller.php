<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Composante;
use App\Entity\ExportV2Modele;
use App\Entity\User;
use App\Enums\EtatDpeEnum;
use App\Navigation\Breadcrumb\Attribute\Breadcrumb;
use App\Repository\ComposanteRepository;
use App\Repository\ExportV2ModeleRepository;
use App\Repository\TypeDiplomeRepository;
use App\Service\ExportV2\Dto\ExportV2Filter;
use App\Service\ExportV2\ExportV2ColumnCatalog;
use App\Service\ExportV2\ExportV2ExcelExporter;
use App\Service\ExportV2\ExportV2PresetRegistry;
use App\Service\ExportV2\ExportV2QueryService;
use App\Service\ExportV2\ExportV2TableBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ExportV2Controller extends BaseController
{
    #[Route('/export/v2', name: 'app_export_v2_index', methods: ['GET'])]
    #[Breadcrumb(menuKey: 'pilotage.exports')]
    #[Breadcrumb(label: 'Export V2')]
    public function index(
        Request                $request,
        ExportV2PresetRegistry $presetRegistry,
        ExportV2ColumnCatalog  $columnCatalog,
        ExportV2QueryService   $queryService,
        ComposanteRepository   $composanteRepository,
        TypeDiplomeRepository  $typeDiplomeRepository,
    ): Response
    {
        $this->denyGlobalAccess();

        $filter = ExportV2Filter::fromArray($request->query->all());

        return $this->renderIndex(
            $filter,
            null,
            $presetRegistry,
            $columnCatalog,
            $queryService,
            $composanteRepository,
            $typeDiplomeRepository,
        );
    }

    private function denyGlobalAccess(): void
    {
        if (!$this->isGlobalAuthorized()) {
            throw $this->createAccessDeniedException();
        }
    }

    private function isGlobalAuthorized(): bool
    {
        return $this->isGranted('ROLE_ADMIN')
            || $this->isGranted('ROLE_SES')
            || $this->isGranted('SHOW', [
                'route' => 'app_etablissement',
                'subject' => 'etablissement',
            ]);
    }

    private function renderIndex(
        ExportV2Filter         $filter,
        ?Composante            $lockedComposante,
        ExportV2PresetRegistry $presetRegistry,
        ExportV2ColumnCatalog  $columnCatalog,
        ExportV2QueryService   $queryService,
        ComposanteRepository   $composanteRepository,
        TypeDiplomeRepository  $typeDiplomeRepository,
    ): Response
    {
        $user = $this->getCurrentUser();
        $isGlobalManager = $this->isGlobalAuthorized();

        $savedModelePresets = $presetRegistry->getSavedModelePresets($user, $isGlobalManager, $lockedComposante);
        $detailPresets = $presetRegistry->getDetailPresets();
        $customPreset = $presetRegistry->getPreset('custom', $user, $isGlobalManager, $lockedComposante);

        $etablissementPresets = [];
        $adminSesPresets = [];
        $composantePresets = [];
        $personnelPresets = [];
        foreach ($savedModelePresets as $preset) {
            match ($preset->visibilite) {
                ExportV2Modele::VISIBILITE_ETABLISSEMENT => $etablissementPresets[] = $preset,
                ExportV2Modele::VISIBILITE_ADMIN_SES => $adminSesPresets[] = $preset,
                ExportV2Modele::VISIBILITE_COMPOSANTE => $composantePresets[] = $preset,
                default => $personnelPresets[] = $preset,
            };
        }

        $activePreset = $presetRegistry->getPreset($filter->preset, $user, $isGlobalManager, $lockedComposante);
        $resolvedColumnKeys = $presetRegistry->resolveColumnKeys($filter, $user, $isGlobalManager, $lockedComposante);
        $queryParams = $this->buildQueryParams($filter, $lockedComposante);

        $allPresets = array_merge($savedModelePresets, $detailPresets, [$customPreset]);
        $presetsPayload = [];
        foreach ($allPresets as $preset) {
            $presetsPayload[$preset->code] = [
                'code' => $preset->code,
                'label' => $preset->label,
                'description' => $preset->description,
                'granularity' => $preset->granularity,
                'defaultColumns' => $preset->isDetail()
                    ? []
                    : $presetRegistry->resolveColumnKeys(new ExportV2Filter(preset: $preset->code), $user, $isGlobalManager, $lockedComposante),
                'defaultAlternanceOnly' => $preset->defaultAlternanceOnly,
                'modeleId' => $preset->modeleId,
                'visibilite' => $preset->visibilite,
                'composanteLabel' => $preset->composanteLabel,
            ];
        }

        $defaultPresetCode = $savedModelePresets !== [] ? $savedModelePresets[0]->code : 'custom';
        $scopeChoices = $queryService->findScopeChoices($this->getCampagneCollecte(), $filter);

        $builderParams = [];
        if ($activePreset->modeleId !== null) {
            $builderParams = ['modeleId' => $activePreset->modeleId];
        } elseif ($filter->preset === 'custom' && $resolvedColumnKeys !== []) {
            $builderParams = ['columns' => $resolvedColumnKeys];
        } elseif (!$activePreset->isDetail() && $defaultPresetCode !== 'custom') {
            $builderParams = ['preset' => $activePreset->code];
        }

        $builderUrl = $lockedComposante instanceof Composante
            ? $this->generateUrl('app_export_v2_composante_builder', array_merge(['composante' => $lockedComposante->getId()], $builderParams))
            : $this->generateUrl('app_export_v2_builder', $builderParams);

        return $this->render('export_v2/index.html.twig', [
            'filter' => $filter,
            'lockedComposante' => $lockedComposante,
            'etablissementPresets' => $etablissementPresets,
            'adminSesPresets' => $adminSesPresets,
            'composantePresets' => $composantePresets,
            'personnelPresets' => $personnelPresets,
            'detailPresets' => $detailPresets,
            'savedModelePresets' => $savedModelePresets,
            'activePreset' => $activePreset,
            'defaultPresetCode' => $defaultPresetCode,
            'entityGroups' => $columnCatalog->getEntityGroups(),
            'resolvedColumnKeys' => $resolvedColumnKeys,
            'presetsPayload' => $presetsPayload,
            'composantes' => $lockedComposante === null ? $composanteRepository->findAll() : [],
            'formationChoices' => $scopeChoices['formations'],
            'parcoursChoices' => $scopeChoices['parcours'],
            'typeDiplomes' => $typeDiplomeRepository->findAll(),
            'etatsValidation' => $this->getValidationFilterChoices(),
            'previewUrl' => $this->generateUrl('app_export_v2_preview', $queryParams),
            'downloadUrl' => $this->generateUrl('app_export_v2_download', $queryParams),
            'scopeOptionsUrl' => $this->generateUrl('app_export_v2_scope_options'),
            'builderUrl' => $builderUrl,
        ]);
    }

    private function getCurrentUser(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildQueryParams(ExportV2Filter $filter, ?Composante $lockedComposante): array
    {
        $params = [
            'preset' => $filter->preset,
        ];

        if ($lockedComposante instanceof Composante) {
            $params['composante'] = $lockedComposante->getId();
        } else {
            $params['composanteScope'] = $filter->composanteScope;
            if ($filter->composanteIds !== []) {
                $params['composantes'] = $filter->composanteIds;
            }
        }

        if ($filter->formationIds !== []) {
            $params['formations'] = $filter->formationIds;
        }
        if ($filter->parcoursIds !== []) {
            $params['parcoursIds'] = $filter->parcoursIds;
        }
        if ($filter->selectedDpeIds !== []) {
            $params['selectedDpeIds'] = $filter->selectedDpeIds;
        }
        if ($filter->typeDiplomeIds !== []) {
            $params['typeDiplomes'] = $filter->typeDiplomeIds;
        }
        if ($filter->etatOuverture !== null) {
            $params['etatOuverture'] = $filter->etatOuverture;
        }
        if ($filter->etatValidation !== null) {
            $params['etatValidation'] = $filter->etatValidation;
        }
        if ($filter->alternanceOnly) {
            $params['alternanceOnly'] = '1';
        }
        if ($filter->search !== null) {
            $params['search'] = $filter->search;
        }
        if ($filter->columns !== []) {
            $params['columns'] = $filter->columns;
        }
        if ($filter->blocks !== []) {
            $params['blocks'] = $filter->blocks;
        }

        return $params;
    }

    /**
     * @return array<string, string>
     */
    private function getValidationFilterChoices(): array
    {
        $cases = [
            EtatDpeEnum::initialisation_dpe,
            EtatDpeEnum::autorisation_saisie,
            EtatDpeEnum::en_cours_redaction,
            EtatDpeEnum::tacite_reconduction,
            EtatDpeEnum::soumis_parcours,
            EtatDpeEnum::soumis_dpe_composante,
            EtatDpeEnum::soumis_conseil,
            EtatDpeEnum::soumis_central,
            EtatDpeEnum::soumis_cfvu,
            EtatDpeEnum::valide_cfvu,
            EtatDpeEnum::valide_sans_cfvu,
            EtatDpeEnum::valide_ses,
            EtatDpeEnum::non_ouverture_ses,
            EtatDpeEnum::non_ouverture_cfvu,
            EtatDpeEnum::non_ouverture,
        ];

        $choices = [];
        foreach ($cases as $case) {
            $choices[$case->value] = $case->libelle();
        }

        return $choices;
    }

    #[Route('/export/v2/composante/{composante}', name: 'app_export_v2_composante_index', methods: ['GET'])]
    #[Breadcrumb(label: 'Pilotage', route: 'app_section_pilotage')]
    #[Breadcrumb(label: 'Export V2')]
    public function composante(
        Composante             $composante,
        Request                $request,
        ExportV2PresetRegistry $presetRegistry,
        ExportV2ColumnCatalog  $columnCatalog,
        ExportV2QueryService   $queryService,
        ComposanteRepository   $composanteRepository,
        TypeDiplomeRepository  $typeDiplomeRepository,
    ): Response
    {
        $this->denyComposanteAccess($composante);

        $filter = ExportV2Filter::fromArray($request->query->all(), $composante->getId());

        return $this->renderIndex(
            $filter,
            $composante,
            $presetRegistry,
            $columnCatalog,
            $queryService,
            $composanteRepository,
            $typeDiplomeRepository,
        );
    }

    private function denyComposanteAccess(Composante $composante): void
    {
        if ($this->isGlobalAuthorized()) {
            return;
        }

        if (!$this->isGranted('SHOW', [
            'route' => 'app_composante',
            'subject' => $composante,
        ])) {
            throw $this->createAccessDeniedException();
        }
    }

    #[Route('/export/v2/constructeur', name: 'app_export_v2_builder', methods: ['GET'])]
    #[Breadcrumb(menuKey: 'pilotage.exports')]
    #[Breadcrumb(label: 'Export V2', route: 'app_export_v2_index')]
    #[Breadcrumb(label: 'Constructeur de modèles')]
    public function builder(
        Request                  $request,
        ExportV2PresetRegistry   $presetRegistry,
        ExportV2ColumnCatalog    $columnCatalog,
        ExportV2ModeleRepository $modeleRepository,
        ComposanteRepository $composanteRepository,
    ): Response
    {
        $this->denyGlobalAccess();

        return $this->renderBuilder($request, null, $presetRegistry, $columnCatalog, $modeleRepository, $composanteRepository);
    }

    private function renderBuilder(
        Request                  $request,
        ?Composante              $lockedComposante,
        ExportV2PresetRegistry   $presetRegistry,
        ExportV2ColumnCatalog    $columnCatalog,
        ExportV2ModeleRepository $modeleRepository,
        ComposanteRepository $composanteRepository,
    ): Response
    {
        $user = $this->getCurrentUser();
        $isGlobalManager = $this->isGlobalAuthorized();

        $editingModele = null;
        $rawModeleId = $request->query->get('modeleId');
        if (is_string($rawModeleId) && ctype_digit(trim($rawModeleId))) {
            $candidate = $modeleRepository->find((int)trim($rawModeleId));
            if ($candidate instanceof ExportV2Modele) {
                if (!$presetRegistry->isModeleVisibleForContext($candidate, $user, $isGlobalManager, $lockedComposante)) {
                    throw $this->createAccessDeniedException();
                }
                $editingModele = $candidate;
            }
        }

        $savedModeles = $modeleRepository->findVisibleForContext($user, $isGlobalManager, $lockedComposante);
        $starterPresets = $presetRegistry->getSavedModelePresets($user, $isGlobalManager, $lockedComposante);

        $rawPreset = trim((string)$request->query->get('preset', ''));
        $rawColumns = $request->query->all('columns');
        $explicitColumns = $columnCatalog->normalizeColumnKeys(array_map('strval', $rawColumns));

        if ($editingModele instanceof ExportV2Modele) {
            $selectedColumns = $columnCatalog->normalizeColumnKeys($editingModele->getColumnKeys());
            $starterPreset = 'modele_' . $editingModele->getId();
        } elseif ($explicitColumns !== []) {
            $selectedColumns = $explicitColumns;
            $starterPreset = 'custom';
        } elseif ($rawPreset !== '' && !$presetRegistry->getPreset($rawPreset, $user, $isGlobalManager, $lockedComposante)->isDetail()) {
            $resolvedStarter = $presetRegistry->getPreset($rawPreset, $user, $isGlobalManager, $lockedComposante);
            $selectedColumns = $presetRegistry->resolveColumnKeys(new ExportV2Filter(preset: $resolvedStarter->code), $user, $isGlobalManager, $lockedComposante);
            $starterPreset = $resolvedStarter->code;
        } elseif ($request->query->getBoolean('scratch')) {
            $selectedColumns = [];
            $starterPreset = 'custom';
        } elseif ($starterPresets !== []) {
            $selectedColumns = $columnCatalog->normalizeColumnKeys($starterPresets[0]->defaultColumns);
            $starterPreset = $starterPresets[0]->code;
        } else {
            $selectedColumns = [];
            $starterPreset = 'custom';
        }

        $definitionsByKey = $columnCatalog->getDefinitionsByKey();
        $selectedDefinitions = [];
        foreach ($selectedColumns as $key) {
            if (isset($definitionsByKey[$key])) {
                $selectedDefinitions[] = $definitionsByKey[$key];
            }
        }

        $previewParams = [
            'preset' => 'custom',
            'columns' => $selectedColumns,
            'limit' => 15,
            'frameId' => 'export_v2_builder_preview_frame',
        ];
        if ($lockedComposante instanceof Composante) {
            $previewParams['composante'] = $lockedComposante->getId();
        }

        $canEditCurrentModele = $editingModele instanceof ExportV2Modele
            && $presetRegistry->canManageModele($editingModele, $user, $isGlobalManager);

        $manageableMap = [];
        foreach ($savedModeles as $modele) {
            if ($modele->getId() !== null) {
                $manageableMap[$modele->getId()] = $presetRegistry->canManageModele($modele, $user, $isGlobalManager);
            }
        }

        $defaultVisibilite = match (true) {
            $editingModele instanceof ExportV2Modele && $canEditCurrentModele => $editingModele->getVisibilite(),
            $lockedComposante instanceof Composante => ExportV2Modele::VISIBILITE_COMPOSANTE,
            $isGlobalManager => ExportV2Modele::VISIBILITE_ETABLISSEMENT,
            default => ExportV2Modele::VISIBILITE_PERSONNEL,
        };

        $defaultComposanteId = match (true) {
            $editingModele instanceof ExportV2Modele && $editingModele->getComposante() !== null => $editingModele->getComposante()->getId(),
            $lockedComposante instanceof Composante => $lockedComposante->getId(),
            default => null,
        };

        $backUrl = $lockedComposante instanceof Composante
            ? $this->generateUrl('app_export_v2_composante_index', ['composante' => $lockedComposante->getId()])
            : $this->generateUrl('app_export_v2_index');

        return $this->render('export_v2/builder.html.twig', [
            'lockedComposante' => $lockedComposante,
            'composantes' => $isGlobalManager ? $composanteRepository->findAll() : [],
            'entityGroups' => $columnCatalog->getEntityGroups(),
            'definitionsByKey' => $definitionsByKey,
            'selectedColumns' => $selectedColumns,
            'selectedDefinitions' => $selectedDefinitions,
            'starterPreset' => $starterPreset,
            'starterPresets' => $starterPresets,
            'savedModeles' => $savedModeles,
            'manageableMap' => $manageableMap,
            'editingModele' => $editingModele,
            'canEditCurrentModele' => $canEditCurrentModele,
            'defaultVisibilite' => $defaultVisibilite,
            'defaultComposanteId' => $defaultComposanteId,
            'currentUser' => $user,
            'isGlobalManager' => $isGlobalManager,
            'previewUrl' => $this->generateUrl('app_export_v2_preview', $previewParams),
            'backUrl' => $backUrl,
        ]);
    }

    #[Route('/export/v2/composante/{composante}/constructeur', name: 'app_export_v2_composante_builder', methods: ['GET'])]
    #[Breadcrumb(label: 'Pilotage', route: 'app_section_pilotage')]
    #[Breadcrumb(label: 'Export V2')]
    #[Breadcrumb(label: 'Constructeur de modèles')]
    public function composanteBuilder(
        Composante               $composante,
        Request                  $request,
        ExportV2PresetRegistry   $presetRegistry,
        ExportV2ColumnCatalog    $columnCatalog,
        ExportV2ModeleRepository $modeleRepository,
        ComposanteRepository $composanteRepository,
    ): Response
    {
        $this->denyComposanteAccess($composante);

        return $this->renderBuilder($request, $composante, $presetRegistry, $columnCatalog, $modeleRepository, $composanteRepository);
    }

    #[Route('/export/v2/constructeur/save', name: 'app_export_v2_builder_save', methods: ['POST'])]
    public function builderSave(
        Request                  $request,
        ComposanteRepository     $composanteRepository,
        ExportV2ModeleRepository $modeleRepository,
        ExportV2ColumnCatalog    $columnCatalog,
        ExportV2PresetRegistry $presetRegistry,
        EntityManagerInterface   $entityManager,
    ): Response
    {
        $lockedComposante = $this->resolveLockedComposanteFromValue(
            $request->request->get('composante'),
            $composanteRepository,
        );

        if (!$this->isCsrfTokenValid('export_v2_builder_save', (string)$request->request->get('_token', ''))) {
            $this->addFlash('error', 'Jeton CSRF invalide. Veuillez réessayer.');

            return $this->redirectToBuilder($lockedComposante);
        }

        $user = $this->getCurrentUser();
        $isGlobalManager = $this->isGlobalAuthorized();

        $rawModeleId = $request->request->get('modeleId');
        $editingModele = null;
        if (is_string($rawModeleId) && ctype_digit(trim($rawModeleId))) {
            $editingModele = $modeleRepository->find((int)trim($rawModeleId));
            if (!$editingModele instanceof ExportV2Modele) {
                throw $this->createNotFoundException('Modèle introuvable.');
            }
            if (!$presetRegistry->canManageModele($editingModele, $user, $isGlobalManager)) {
                throw $this->createAccessDeniedException();
            }
        }

        $libelle = trim((string)$request->request->get('libelle', ''));
        $description = trim((string)$request->request->get('description', ''));
        $rawColumns = $request->request->all('columns');
        $columnKeys = $columnCatalog->normalizeColumnKeys(array_map('strval', $rawColumns));

        if ($libelle === '' || $columnKeys === []) {
            $this->addFlash('error', 'Veuillez renseigner un nom de modèle et sélectionner au moins une colonne.');

            return $this->redirectToBuilder($lockedComposante, $editingModele?->getId());
        }

        $rawVisibilite = trim((string)$request->request->get('visibilite', ''));
        if ($rawVisibilite === '') {
            $legacyPartage = filter_var($request->request->get('partage', false), FILTER_VALIDATE_BOOLEAN);
            $rawVisibilite = $legacyPartage
                ? ($lockedComposante instanceof Composante ? ExportV2Modele::VISIBILITE_COMPOSANTE : ExportV2Modele::VISIBILITE_ETABLISSEMENT)
                : ExportV2Modele::VISIBILITE_PERSONNEL;
        }

        if (!$isGlobalManager) {
            $visibilite = $rawVisibilite === ExportV2Modele::VISIBILITE_COMPOSANTE
                ? ExportV2Modele::VISIBILITE_COMPOSANTE
                : ExportV2Modele::VISIBILITE_PERSONNEL;
            $targetComposante = $lockedComposante;
        } else {
            $visibilite = in_array($rawVisibilite, ExportV2Modele::VISIBILITES, true)
                ? $rawVisibilite
                : ExportV2Modele::VISIBILITE_PERSONNEL;

            if ($visibilite === ExportV2Modele::VISIBILITE_COMPOSANTE) {
                $rawTargetComposanteId = trim((string)$request->request->get('composanteId', ''));
                if ($rawTargetComposanteId !== '' && ctype_digit($rawTargetComposanteId)) {
                    $targetComposante = $composanteRepository->find((int)$rawTargetComposanteId);
                } else {
                    $targetComposante = $lockedComposante;
                }

                if (!$targetComposante instanceof Composante) {
                    $this->addFlash('error', 'Veuillez sélectionner la composante associée à ce modèle.');

                    return $this->redirectToBuilder($lockedComposante, $editingModele?->getId());
                }
            } elseif ($visibilite === ExportV2Modele::VISIBILITE_PERSONNEL) {
                $targetComposante = $lockedComposante;
            } else {
                $targetComposante = null;
            }
        }

        $modele = $editingModele ?? new ExportV2Modele();
        if ($editingModele === null) {
            $modele->setAuteur($user);
        }

        $modele
            ->setLibelle(mb_substr($libelle, 0, 120))
            ->setDescription($description !== '' ? mb_substr($description, 0, 255) : null)
            ->setColumnKeys($columnKeys)
            ->setVisibilite($visibilite)
            ->setComposante($targetComposante)
            ->setDefaultAlternanceOnly(filter_var($request->request->get('defaultAlternanceOnly', false), FILTER_VALIDATE_BOOLEAN));

        $entityManager->persist($modele);
        $entityManager->flush();

        $this->addFlash('success', sprintf('Le modèle "%s" a été enregistré.', $modele->getLibelle()));

        if ($lockedComposante instanceof Composante) {
            return $this->redirectToRoute('app_export_v2_composante_index', [
                'composante' => $lockedComposante->getId(),
                'preset' => 'modele_' . $modele->getId(),
            ]);
        }

        return $this->redirectToRoute('app_export_v2_index', [
            'preset' => 'modele_' . $modele->getId(),
        ]);
    }

    private function resolveLockedComposanteFromValue(
        mixed                $rawId,
        ComposanteRepository $composanteRepository,
    ): ?Composante
    {
        if ($rawId === null || trim((string)$rawId) === '') {
            $this->denyGlobalAccess();

            return null;
        }

        if (!ctype_digit(trim((string)$rawId))) {
            throw $this->createNotFoundException('Composante invalide.');
        }

        $composante = $composanteRepository->find((int)$rawId);
        if (!$composante instanceof Composante) {
            throw $this->createNotFoundException('Composante introuvable.');
        }

        $this->denyComposanteAccess($composante);

        return $composante;
    }

    private function redirectToBuilder(?Composante $lockedComposante, ?int $modeleId = null): Response
    {
        $params = $modeleId !== null ? ['modeleId' => $modeleId] : [];
        if ($lockedComposante instanceof Composante) {
            return $this->redirectToRoute('app_export_v2_composante_builder', array_merge(
                ['composante' => $lockedComposante->getId()],
                $params,
            ));
        }

        return $this->redirectToRoute('app_export_v2_builder', $params);
    }

    #[Route('/export/v2/modele/{modele}/delete', name: 'app_export_v2_modele_delete', methods: ['POST'])]
    public function deleteModele(
        ExportV2Modele         $modele,
        Request                $request,
        ComposanteRepository   $composanteRepository,
        ExportV2PresetRegistry $presetRegistry,
        EntityManagerInterface $entityManager,
    ): Response
    {
        $lockedComposante = $this->resolveLockedComposanteFromValue(
            $request->request->get('composante'),
            $composanteRepository,
        );

        $user = $this->getCurrentUser();
        $isGlobalManager = $this->isGlobalAuthorized();
        if (
            !$presetRegistry->canManageModele($modele, $user, $isGlobalManager)
            || ($lockedComposante instanceof Composante && !$isGlobalManager && $modele->getComposante()?->getId() !== $lockedComposante->getId())
        ) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('export_v2_modele_delete_' . $modele->getId(), (string)$request->request->get('_token', ''))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');

            return $this->redirectToBuilder($lockedComposante);
        }

        $label = $modele->getLibelle();
        $entityManager->remove($modele);
        $entityManager->flush();

        $this->addFlash('success', sprintf('Le modèle "%s" a été supprimé.', $label));

        return $this->redirectToBuilder($lockedComposante);
    }

    #[Route('/export/v2/scope-options', name: 'app_export_v2_scope_options', methods: ['GET'])]
    public function scopeOptions(
        Request              $request,
        ComposanteRepository $composanteRepository,
        ExportV2QueryService $queryService,
    ): JsonResponse
    {
        $lockedComposante = $this->resolveAndAuthorizeLockedComposante($request, $composanteRepository);
        $filter = ExportV2Filter::fromArray($request->query->all(), $lockedComposante?->getId());

        return $this->json($queryService->findScopeChoices($this->getCampagneCollecte(), $filter));
    }

    private function resolveAndAuthorizeLockedComposante(
        Request              $request,
        ComposanteRepository $composanteRepository,
    ): ?Composante
    {
        return $this->resolveLockedComposanteFromValue(
            $request->query->get('composante'),
            $composanteRepository,
        );
    }

    #[Route('/export/v2/preview', name: 'app_export_v2_preview', methods: ['GET'])]
    public function preview(
        Request              $request,
        ComposanteRepository $composanteRepository,
        ExportV2TableBuilder $tableBuilder,
    ): Response
    {
        $lockedComposante = $this->resolveAndAuthorizeLockedComposante($request, $composanteRepository);
        $filter = ExportV2Filter::fromArray($request->query->all(), $lockedComposante?->getId());
        $user = $this->getCurrentUser();
        $isGlobalManager = $this->isGlobalAuthorized();

        $rawLimit = $request->query->get('limit');
        $limit = (is_string($rawLimit) && ctype_digit($rawLimit) && (int)$rawLimit > 0)
            ? min(ExportV2TableBuilder::DEFAULT_PREVIEW_LIMIT, (int)$rawLimit)
            : ExportV2TableBuilder::DEFAULT_PREVIEW_LIMIT;

        $frameId = (string)$request->query->get('frameId', 'export_v2_preview_frame');
        if (!in_array($frameId, ['export_v2_preview_frame', 'export_v2_builder_preview_frame'], true)) {
            $frameId = 'export_v2_preview_frame';
        }

        $table = $tableBuilder->buildPreviewTable(
            $this->getCampagneCollecte(),
            $filter,
            $limit,
            $user,
            $isGlobalManager,
            $lockedComposante,
        );
        $downloadUrl = $this->generateUrl('app_export_v2_download', $this->buildQueryParams($filter, $lockedComposante));

        return $this->render('export_v2/_preview_frame.html.twig', [
            'table' => $table,
            'filter' => $filter,
            'downloadUrl' => $downloadUrl,
            'frameId' => $frameId,
            'hideRowSelection' => $frameId === 'export_v2_builder_preview_frame',
        ]);
    }

    #[Route('/export/v2/download', name: 'app_export_v2_download', methods: ['GET'])]
    public function download(
        Request               $request,
        ComposanteRepository  $composanteRepository,
        ExportV2TableBuilder  $tableBuilder,
        ExportV2ExcelExporter $excelExporter,
    ): Response
    {
        $lockedComposante = $this->resolveAndAuthorizeLockedComposante($request, $composanteRepository);
        $filter = ExportV2Filter::fromArray($request->query->all(), $lockedComposante?->getId());
        $user = $this->getCurrentUser();
        $isGlobalManager = $this->isGlobalAuthorized();

        $campagne = $this->getCampagneCollecte();
        $table = $tableBuilder->buildExportTable($campagne, $filter, $user, $isGlobalManager, $lockedComposante);

        return $excelExporter->export($table, $campagne);
    }
}
