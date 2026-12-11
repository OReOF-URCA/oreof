<?php

declare(strict_types=1);

namespace App\Service\Parcours;

use App\Entity\CampagneCollecte;
use App\Entity\Parcours;
use App\Entity\Ville;
use App\Service\Export\OreofSpreadsheetRenderer;
use App\Utils\CleanTexte;
use App\Utils\Tools;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Symfony\Component\HttpFoundation\Response;

final class PilotageParcoursExcelExporter
{
    private const TEMPLATE = 'admin/pilotage/export_parcours_excel.html.twig';

    public function __construct(
        private readonly OreofSpreadsheetRenderer $spreadsheetRenderer,
    )
    {
    }

    /**
     * @param list<Parcours> $parcoursList
     */
    public function exportDescriptifs(array $parcoursList, ?CampagneCollecte $campagne = null): Response
    {
        return $this->export(
            parcoursList: $parcoursList,
            sheetTitle: 'Descriptifs parcours',
            documentTitle: 'Descriptifs des parcours',
            subtitle: 'Textes automatiques et manuels de présentation',
            filenamePrefix: 'export-descriptifs-parcours',
            extraHeaders: ['Texte automatique', 'Texte manuel'],
            extraColumnsResolver: fn(Parcours $parcours): array => [
                $this->cleanText($parcours->getDescriptifHautPageAutomatique()),
                $this->cleanText($parcours->getDescriptifHautPage()),
            ],
            campagne: $campagne,
        );
    }

    /**
     * @param list<Parcours> $parcoursList
     * @param list<string> $extraHeaders
     * @param callable(Parcours): list<string> $extraColumnsResolver
     */
    private function export(
        array             $parcoursList,
        string            $sheetTitle,
        string $documentTitle,
        string $subtitle,
        string            $filenamePrefix,
        array             $extraHeaders,
        callable          $extraColumnsResolver,
        ?CampagneCollecte $campagne = null,
    ): Response
    {
        $sorted = $this->sortParcours($parcoursList);
        $rows = [];

        foreach ($sorted as $parcours) {
            $formation = $parcours->getFormation();
            $rows[] = [
                'id_parcours' => $parcours->getId() ?? '',
                'composante' => $formation?->getComposantePorteuse()?->getLibelle() ?? '',
                'type_diplome' => $formation?->getTypeDiplome()?->getLibelle() ?? '',
                'formation' => $formation?->getDisplayLong() ?: ($formation?->getDisplay() ?? ''),
                'parcours' => $parcours->getDisplay(),
                'ville' => $this->resolveVille($parcours),
                'extra' => $extraColumnsResolver($parcours),
            ];
        }

        $lastCol = Coordinate::stringFromColumnIndex(6 + count($extraHeaders));
        $suffix = $campagne?->getLibelle()
            ? $campagne->getLibelle() . '-' . (new DateTimeImmutable())->format('Ymd-His')
            : (new DateTimeImmutable())->format('Ymd-His');
        $filename = (string)Tools::FileName($filenamePrefix . '-' . $suffix, 60) . '.xlsx';

        return $this->spreadsheetRenderer->renderFromTemplate(
            self::TEMPLATE,
            [
                'sheet_title' => $sheetTitle,
                'last_col' => $lastCol,
                'extra_headers' => $extraHeaders,
                'rows' => $rows,
            ],
            $filename,
            [
                'official' => false,
                'title' => $documentTitle,
                'subtitle' => $subtitle,
                'campagne' => $campagne,
                'bannerBottomRow' => 2,
            ],
        );
    }

    /**
     * @param list<Parcours> $parcoursList
     *
     * @return list<Parcours>
     */
    private function sortParcours(array $parcoursList): array
    {
        usort($parcoursList, static function (Parcours $a, Parcours $b): int {
            $fa = $a->getFormation();
            $fb = $b->getFormation();

            return [
                    $fa?->getComposantePorteuse()?->getLibelle() ?? '',
                    $fa?->getTypeDiplome()?->getLibelle() ?? '',
                    $fa?->getDisplayLong() ?: ($fa?->getDisplay() ?? ''),
                    $a->getDisplay(),
                ] <=> [
                    $fb?->getComposantePorteuse()?->getLibelle() ?? '',
                    $fb?->getTypeDiplome()?->getLibelle() ?? '',
                    $fb?->getDisplayLong() ?: ($fb?->getDisplay() ?? ''),
                    $b->getDisplay(),
                ];
        });

        return $parcoursList;
    }

    private function resolveVille(Parcours $parcours): string
    {
        $ville = $parcours->getLocalisation() ?? $parcours->getVille();
        if ($ville instanceof Ville) {
            return trim((string)($ville->getLibelle() ?? ''));
        }

        $villes = [];
        foreach ($parcours->getFormation()?->getLocalisationMention() ?? [] as $loc) {
            $libelle = trim((string)($loc->getLibelle() ?? ''));
            if ($libelle !== '') {
                $villes[] = $libelle;
            }
        }

        return implode(', ', array_values(array_unique($villes)));
    }

    private function cleanText(?string $texte): string
    {
        if ($texte === null || trim($texte) === '') {
            return '';
        }

        $normalized = preg_replace('/<(?:br\s*\/?|\/(?:p|div|li))>/i', "\n", $texte) ?? $texte;
        $cleaned = CleanTexte::cleanTextArea($normalized, true) ?? '';
        $decoded = html_entity_decode($cleaned, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = str_replace("\xc2\xa0", ' ', $decoded);

        return trim($decoded);
    }

    /**
     * @param list<Parcours> $parcoursList
     */
    public function exportLiensCourts(array $parcoursList, ?CampagneCollecte $campagne = null): Response
    {
        return $this->export(
            parcoursList: $parcoursList,
            sheetTitle: 'Liens courts parcours',
            documentTitle: 'Liens courts des parcours',
            subtitle: 'URLs courtes générées pour les fiches parcours',
            filenamePrefix: 'export-liens-courts-parcours',
            extraHeaders: ['Lien court'],
            extraColumnsResolver: static fn(Parcours $parcours): array => [
                trim((string)($parcours->getLienCourt() ?? '')),
            ],
            campagne: $campagne,
        );
    }
}
