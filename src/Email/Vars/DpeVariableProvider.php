<?php

declare(strict_types=1);

namespace App\Email\Vars;

use App\Entity\DpeParcours;

final class DpeVariableProvider implements VariableProviderInterface
{
    public function getNamespace(): string
    {
        return 'dpe';
    }

    public function provide(array $context): array
    {
        $dpe = $context['dpeParcours'] ?? null;

        $etatValidation = null;
        $etatPublication = null;
        $version = null;
        $etatReconduction = null;

        if ($dpe instanceof DpeParcours) {
            $etatValidation = $dpe->getEtatValidationPlace();
            $pubPlace = array_key_first($dpe->getEtatPublication());
            $etatPublication = is_string($pubPlace) && $pubPlace !== '' ? $pubPlace : null;
            $version = $dpe->getVersion();
            $etatReconduction = $dpe->getEtatReconduction()?->value;
        } elseif (is_array($dpe)) {
            $etatValidation = is_string($dpe['etatValidation'] ?? null) ? $dpe['etatValidation'] : null;
            $etatPublication = is_string($dpe['etatPublication'] ?? null) ? $dpe['etatPublication'] : null;
            $version = is_string($dpe['version'] ?? null) ? $dpe['version'] : null;
            $etatReconduction = is_string($dpe['etatReconduction'] ?? null) ? $dpe['etatReconduction'] : null;
        }

        return [
            'etatValidation' => $etatValidation ?: null,
            'etatPublication' => $etatPublication ?: null,
            'version' => $version ?: null,
            'etatReconduction' => $etatReconduction ?: null,
        ];
    }

    public function describe(): array
    {
        return [
            'dpe.etatValidation' => 'État courant de validation DPE du parcours',
            'dpe.etatPublication' => 'État courant de publication du parcours',
            'dpe.version' => 'Version DPE du parcours',
            'dpe.etatReconduction' => 'Type de modification DPE (création, modification, reconduction...)',
        ];
    }

    public function previewDefaults(): array
    {
        return [
            'etatValidation' => 'soumis_conseil',
            'etatPublication' => 'non_publie',
            'version' => '1.0',
            'etatReconduction' => 'MODIFICATION',
        ];
    }
}
