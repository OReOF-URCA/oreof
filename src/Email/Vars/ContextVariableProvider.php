<?php
declare(strict_types=1);

namespace App\Email\Vars;

final class ContextVariableProvider implements VariableProviderInterface
{
    public function getNamespace(): string
    {
        return 'context';
    }

    public function provide(array $context): array
    {
        $motif = isset($context['motif']) && is_string($context['motif']) && $context['motif'] !== ''
            ? $context['motif']
            : null;

        $rawDate = $context['date'] ?? ($context['dateCfvu'] ?? ($context['dateConseil'] ?? ($context['datePublication'] ?? null)));
        $date = null;
        if ($rawDate instanceof \DateTimeInterface) {
            $date = $rawDate->format('d/m/Y');
        } elseif (is_string($rawDate) && $rawDate !== '') {
            $date = $rawDate;
        }

        $url = isset($context['url']) && is_string($context['url']) && $context['url'] !== ''
            ? $context['url']
            : null;

        $composante = null;
        if (isset($context['composante']) && is_object($context['composante']) && method_exists($context['composante'], 'getLibelle')) {
            $composante = $context['composante']->getLibelle();
        } elseif (isset($context['composante']) && is_string($context['composante'])) {
            $composante = $context['composante'];
        }

        $fiche = null;
        if (isset($context['fiche']) && is_object($context['fiche']) && method_exists($context['fiche'], 'getLibelle')) {
            $fiche = $context['fiche']->getLibelle();
        } elseif (isset($context['fiche']) && is_string($context['fiche'])) {
            $fiche = $context['fiche'];
        }

        $actor = null;
        $rawActor = $context['actor'] ?? null;
        if (is_object($rawActor) && method_exists($rawActor, 'getDisplay')) {
            $actor = $rawActor->getDisplay();
        } elseif (is_string($rawActor) && $rawActor !== '') {
            $actor = $rawActor;
        }

        return [
            'motif' => $motif,
            'date' => $date,
            'url' => $url,
            'composante' => $composante,
            'fiche' => $fiche,
            'actor' => $actor ?: null,
        ];
    }

    public function describe(): array
    {
        return [
            'context.motif' => 'Motif de refus ou de réserves',
            'context.date' => 'Date associée à la transition (CFVU, conseil, publication...)',
            'context.url' => 'Lien direct vers la ressource concernée',
            'context.composante' => 'Libellé de la composante porteuse',
            'context.fiche' => 'Libellé de la fiche matière (si applicable)',
            'context.actor' => 'Nom de l\'utilisateur ayant déclenché l\'action',
        ];
    }

    public function previewDefaults(): array
    {
        return [
            'motif' => 'Exemple d\'un motif de refus ou de réserves',
            'date' => '15/06/2026',
            'url' => 'https://oreof.univ-reims.fr/parcours/v2/42/modifier',
            'composante' => 'UFR Sciences Exactes et Naturelles',
            'fiche' => 'Algorithmique avancée (INFO-301)',
            'actor' => 'Jean Responsable',
        ];
    }
}
