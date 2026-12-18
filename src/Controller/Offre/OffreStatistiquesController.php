<?php

namespace App\Controller\Offre;

use App\Controller\BaseController;
use App\Entity\CampagneCollecte;
use App\Entity\Composante;
use App\Service\Export\OreofSpreadsheetRenderer;
use App\Service\Offre\OffreStatistiquesService;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

final class OffreStatistiquesController extends BaseController
{
    /** @var list<string> */
    private const EXPORT_HEADERS = [
        'Composante',
        'Type de diplôme',
        'Formation',
        'Parcours',
        'Type du parcours',
        'Lieu',
        'Statut parcours',
        'Niveau',
        'Année (ordre)',
        'Capacité d\'accueil',
        'Capacité comptabilisée',
        'Mutualisation / Tronc commun',
        'Proposé au recrutement',
        'Plateformes actives',
    ];

    #[Route('/offrev2/statistiques', name: 'offre_v2_statistiques', methods: ['GET'])]
    #[Route('/offre/composante/{composante}/statistiques', name: 'offre_v2_statistiques_composante', methods: ['GET'])]
    public function index(
        Request $request,
        OffreStatistiquesService $statistiquesService,
        ?Composante $composante = null,
    ): Response {
        $this->denyAccessForStats($composante);
        $campagne = $this->getCampagneCollecte();
        $stats = $statistiquesService->getStats($campagne, $composante, $this->extractFilters($request));

        return $this->render('offre_v2/statistiques.html.twig', $stats);
    }

    #[Route('/offrev2/statistiques/export', name: 'offre_v2_statistiques_export', methods: ['GET'])]
    #[Route('/offre/composante/{composante}/statistiques/export', name: 'offre_v2_statistiques_composante_export', methods: ['GET'])]
    public function exportCsv(
        Request $request,
        OffreStatistiquesService $statistiquesService,
        ?Composante $composante = null,
    ): Response {
        $this->denyAccessForStats($composante);
        $campagne = $this->getCampagneCollecte();
        $stats = $statistiquesService->getStats($campagne, $composante, $this->extractFilters($request));
        $rows = $this->buildExportRows($stats['detailLignes']);

        $response = new StreamedResponse(static function () use ($rows): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            // BOM UTF-8 pour Excel
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, self::EXPORT_HEADERS, ';');

            foreach ($rows as $row) {
                fputcsv($handle, $row, ';');
            }

            fclose($handle);
        });

        $dateStr = (new \DateTimeImmutable())->format('Y-m-d');
        $filename = sprintf('statistiques-places-offre-%s.csv', $dateStr);

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        return $response;
    }

    #[Route('/offrev2/statistiques/export/xlsx', name: 'offre_v2_statistiques_export_xlsx', methods: ['GET'])]
    #[Route('/offre/composante/{composante}/statistiques/export/xlsx', name: 'offre_v2_statistiques_composante_export_xlsx', methods: ['GET'])]
    public function exportXlsx(
        Request                  $request,
        OffreStatistiquesService $statistiquesService,
        OreofSpreadsheetRenderer $spreadsheetRenderer,
        ?Composante              $composante = null,
    ): Response
    {
        $this->denyAccessForStats($composante);
        $campagne = $this->getCampagneCollecte();
        $stats = $statistiquesService->getStats($campagne, $composante, $this->extractFilters($request));
        $rows = $this->buildExportRows($stats['detailLignes']);

        $dateStr = (new \DateTimeImmutable())->format('Y-m-d');
        $filename = sprintf('statistiques-places-offre-%s.xlsx', $dateStr);
        $lastCol = Coordinate::stringFromColumnIndex(count(self::EXPORT_HEADERS));

        return $spreadsheetRenderer->renderFromTemplate(
            'offre_v2/statistiques_export_excel.html.twig',
            [
                'sheet_title' => 'Statistiques offre',
                'last_col' => $lastCol,
                'headers' => self::EXPORT_HEADERS,
                'rows' => $rows,
            ],
            $filename,
            [
                'official' => false,
                'title' => 'Statistiques et synthèse des places',
                'subtitle' => $composante !== null ? ($composante->getLibelle() ?? '') : 'Toutes les composantes',
                'campagne' => $campagne,
                'bannerBottomRow' => 2,
            ],
        );
    }

    private function denyAccessForStats(?Composante $composante): void
    {
        if ($composante !== null) {
            if (!$this->isGranted('ROLE_ADMIN')) {
                $this->denyAccessUnlessGranted('MANAGE', [
                    'route' => 'app_composante',
                    'subject' => $composante,
                ]);
            }
        } else {
            $this->denyAccessUnlessGranted('ROLE_ADMIN');
        }
    }

    /**
     * @return array{
     *     comp: string|null,
     *     type: string|null,
     *     plateforme: string|null,
     *     statut: string,
     *     q: string|null
     * }
     */
    private function extractFilters(Request $request): array
    {
        return [
            'comp' => $request->query->get('comp'),
            'type' => $request->query->get('type'),
            'plateforme' => $request->query->get('plateforme'),
            'statut' => (string)$request->query->get('statut', 'ouvert'),
            'q' => $request->query->get('q'),
        ];
    }

    /**
     * @param list<array<string, mixed>> $detailLignes
     *
     * @return list<list<int|string>>
     */
    private function buildExportRows(array $detailLignes): array
    {
        $rows = [];
        foreach ($detailLignes as $ligne) {
            $rows[] = [
                (string)$ligne['composante'],
                (string)$ligne['typeDiplome'],
                (string)$ligne['formation'],
                (string)$ligne['parcours'],
                (string)($ligne['typeParcours'] ?? ''),
                (string)($ligne['lieu'] ?? ''),
                $ligne['isOuvert'] ? 'Ouvert' : 'Fermé',
                (string)$ligne['niveau'],
                (int)$ligne['ordre'],
                (int)$ligne['capaciteAccueil'],
                (int)$ligne['capaciteComptee'],
                !empty($ligne['mutualisation']) ? (string)$ligne['mutualisation'] : ($ligne['isTc'] ? 'Tronc commun' : 'Non'),
                $ligne['isRecrutement'] ? 'Oui' : 'Non',
                (string)$ligne['plateformes'],
            ];
        }

        return $rows;
    }
}
