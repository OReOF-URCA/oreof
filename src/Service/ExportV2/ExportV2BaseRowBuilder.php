<?php

declare(strict_types=1);

namespace App\Service\ExportV2;

use App\Entity\Parcours;
use App\Entity\Ville;
use App\Service\ExportV2\Dto\ExportV2Column;
use App\Utils\CleanTexte;

final class ExportV2BaseRowBuilder
{
    /**
     * @return list<ExportV2Column>
     */
    public function getBaseColumns(): array
    {
        return [
            new ExportV2Column('base_composante', 'Composante'),
            new ExportV2Column('base_type_diplome', 'Type de diplôme'),
            new ExportV2Column('base_mention', 'Mention'),
            new ExportV2Column('base_parcours', 'Parcours'),
            new ExportV2Column('base_type_parcours', 'Type du parcours'),
            new ExportV2Column('base_lieu', 'Lieu'),
        ];
    }

    /**
     * @return list<string>
     */
    public function extractBaseValues(Parcours $parcours): array
    {
        $formation = $parcours->getFormation();

        return [
            $formation?->getComposantePorteuse()?->getLibelle() ?? '',
            $formation?->getTypeDiplome()?->getLibelle() ?? '',
            $formation?->getDisplay() ?? '',
            $parcours->isParcoursDefaut() ? 'Sans parcours' : $parcours->getDisplay(),
            $parcours->getTypeParcours()?->libelle() ?? '',
            $this->resolveLieu($parcours),
        ];
    }

    public function resolveLieu(Parcours $parcours): string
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

    public function cleanText(?string $texte): string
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
}
