<?php

declare(strict_types=1);

namespace App\Service\ExportV2\Dataset;

use App\Entity\CampagneCollecte;
use App\Entity\Parcours;
use App\Repository\ElementConstitutifRepository;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Service\ExportV2\Dto\ExportV2Filter;
use App\Service\ExportV2\ExportV2QueryService;

final readonly class FichesMatieresDetailDataset implements ExportV2DetailDatasetInterface
{
    public function __construct(
        private ExportV2QueryService         $queryService,
        private ElementConstitutifRepository $elementConstitutifRepository,
    )
    {
    }

    public function getCode(): string
    {
        return 'fiches_matieres';
    }

    public function getLabel(): string
    {
        return 'Fiches EC / matières';
    }

    public function getDescription(): string
    {
        return 'Répertoire des fiches EC/matières de la campagne avec complétude, nombre d\'utilisations et porteur.';
    }

    public function getSheetTitle(): string
    {
        return 'Fiches matières';
    }

    public function getFilenamePrefix(): string
    {
        return 'export-v2-fiches-matieres';
    }

    public function getColumns(): array
    {
        return [
            new ExportV2Column('fm_id', 'ID', align: 'right', type: 'number'),
            new ExportV2Column('fm_libelle', 'Fiche EC/matière', wrap: true),
            new ExportV2Column('fm_referent', 'Référent'),
            new ExportV2Column('fm_complet', 'Complet ?', align: 'center'),
            new ExportV2Column('fm_nb_usages', 'Nb utilisations', align: 'right', type: 'number'),
            new ExportV2Column('fm_hors_diplome', 'Hors diplôme', align: 'center'),
            new ExportV2Column('fm_composante_porteur', 'Composante porteur'),
            new ExportV2Column('fm_mention_porteur', 'Mention porteur'),
            new ExportV2Column('fm_parcours_porteur', 'Parcours porteur'),
            new ExportV2Column('fm_type_parcours_porteur', 'Type du parcours porteur'),
            new ExportV2Column('fm_id_parcours_porteur', 'ID Parcours porteur', align: 'right', type: 'number'),
        ];
    }

    public function buildRows(CampagneCollecte $campagne, ExportV2Filter $filter, ?int $limit = null): array
    {
        $fiches = $this->queryService->findFichesMatieres($campagne, $filter);
        $total = count($fiches);

        if ($limit !== null) {
            $fiches = array_slice($fiches, 0, $limit);
        }

        $ficheIds = [];
        foreach ($fiches as $fiche) {
            if ($fiche->getId() !== null) {
                $ficheIds[] = $fiche->getId();
            }
        }

        $usageCounts = $this->countEcUsagesByFicheIds($ficheIds);

        $rows = [];
        foreach ($fiches as $fiche) {
            $ficheId = $fiche->getId();
            $isHorsDiplome = $fiche->isHorsDiplome() === true;
            $parcours = $fiche->getParcours();
            $formation = $parcours?->getFormation();

            if ($isHorsDiplome) {
                $composantesLabels = [];
                foreach ($fiche->getComposante() as $comp) {
                    $label = trim((string)($comp->getLibelle() ?? ''));
                    if ($label !== '') {
                        $composantesLabels[] = $label;
                    }
                }
                $composantePorteur = $composantesLabels !== [] ? implode(', ', $composantesLabels) : 'Hors diplôme';
                $mentionPorteur = 'Hors diplôme';
                $parcoursPorteur = 'Hors diplôme';
            } else {
                $composantePorteur = $formation?->getComposantePorteuse()?->getLibelle() ?? '';
                $mentionPorteur = $formation?->getDisplayLong() ?: ($formation?->getDisplay() ?? '');
                $parcoursPorteur = match (true) {
                    !$parcours instanceof Parcours => '',
                    $parcours->isParcoursDefaut() => 'Sans parcours',
                    default => $parcours->getDisplay(),
                };
            }

            $rows[] = [
                $ficheId ?? '',
                $fiche->getLibelle() ?? '',
                $fiche->getResponsableFicheMatiere()?->getDisplay() ?? '',
                $fiche->remplissageBrut()->isFull() ? 'Complet' : 'Incomplet',
                $ficheId !== null ? ($usageCounts[$ficheId] ?? 0) : 0,
                $isHorsDiplome ? 'Oui' : 'Non',
                $composantePorteur,
                $mentionPorteur,
                $parcoursPorteur,
                $parcours?->getTypeParcours()?->libelle() ?? '',
                $parcours?->getId() ?? '',
            ];
        }

        return [
            'rows' => $rows,
            'total' => $total,
        ];
    }

    /**
     * @param list<int> $ficheIds
     *
     * @return array<int, int>
     */
    private function countEcUsagesByFicheIds(array $ficheIds): array
    {
        if ($ficheIds === []) {
            return [];
        }

        $counts = [];
        foreach (array_chunk($ficheIds, 500) as $chunk) {
            /** @var list<array{ficheId: int|string, nb: int|string}> $results */
            $results = $this->elementConstitutifRepository->createQueryBuilder('ec')
                ->select('IDENTITY(ec.ficheMatiere) AS ficheId, COUNT(ec.id) AS nb')
                ->where('IDENTITY(ec.ficheMatiere) IN (:ficheIds)')
                ->setParameter('ficheIds', $chunk)
                ->groupBy('ficheId')
                ->getQuery()
                ->getArrayResult();

            foreach ($results as $row) {
                $counts[(int)$row['ficheId']] = (int)$row['nb'];
            }
        }

        return $counts;
    }
}
