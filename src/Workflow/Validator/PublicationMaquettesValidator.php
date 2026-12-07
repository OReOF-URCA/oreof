<?php

declare(strict_types=1);

namespace App\Workflow\Validator;

use App\Entity\DpeParcours;
use App\Service\LheoXMLv2;
use App\TypeDiplome\TypeDiplomeResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Validator pour la publication finale des maquettes et MCCC (step: publication_maquettes).
 *
 * Contrôle :
 * - L'éligibilité dans le workflow administratif (valide_cfvu pour classique, valide_ses/valide_cfvu pour non-classique)
 * - La conformité LHEO / complétude
 * - L'état complet des maquettes (MCCC renseignées, fiches matières validées)
 */
#[AutoconfigureTag('workflow.validator')]
final class PublicationMaquettesValidator extends AbstractStepValidator
{
    private const STEP_CODE = 'publication_maquettes';

    public function __construct(
        EntityManagerInterface     $entityManager,
        TypeDiplomeResolver        $typeDiplomeResolver,
        private readonly LheoXMLv2 $lheoXml,
    )
    {
        parent::__construct($entityManager, $typeDiplomeResolver);
    }

    public function getStepCode(): string
    {
        return self::STEP_CODE;
    }

    public function validate(DpeParcours $dpeParcours): ValidationResult
    {
        $errors = [];
        $warnings = [];
        $checks = [];

        $commonValidation = $this->validateCommonRequirements($dpeParcours);
        $checks[] = ValidationCheck::fromResult('common', 'Données générales du parcours et de la formation', $commonValidation);
        $errors = array_merge($errors, $commonValidation['errors']);
        $warnings = array_merge($warnings, $commonValidation['warnings']);

        $eligibilityValidation = $this->validateEligibility($dpeParcours);
        $checks[] = ValidationCheck::fromResult('eligibility', 'Validation administrative (CFVU / SES) requise', $eligibilityValidation);
        $errors = array_merge($errors, $eligibilityValidation['errors']);
        $warnings = array_merge($warnings, $eligibilityValidation['warnings']);

        if (count($errors) > 0) {
            return ValidationResult::failure($errors, $warnings, $checks);
        }

        $lheoValidation = $this->validateLheoAndCompleteness($dpeParcours);
        $checks[] = ValidationCheck::fromResult('lheo', 'Conformité LHEO et complétude des champs', $lheoValidation);
        $errors = array_merge($errors, $lheoValidation['errors']);
        $warnings = array_merge($warnings, $lheoValidation['warnings']);

        $maquetteValidation = $this->validateMaquetteState($dpeParcours);
        $checks[] = ValidationCheck::fromResult('maquette', 'État des maquettes, MCCC et fiches matières', $maquetteValidation);
        $errors = array_merge($errors, $maquetteValidation['errors']);
        $warnings = array_merge($warnings, $maquetteValidation['warnings']);

        if (count($errors) > 0) {
            return ValidationResult::failure($errors, $warnings, $checks);
        }

        return ValidationResult::success($warnings, $checks);
    }

    /**
     * @return array{errors: ValidationError[], warnings: ValidationWarning[]}
     */
    private function validateEligibility(DpeParcours $dpeParcours): array
    {
        $errors = [];
        $warnings = [];

        if (!$dpeParcours->isEligiblePublicationMaquettes()) {
            $formation = $dpeParcours->getFormation() ?? $dpeParcours->getParcours()?->getFormation();
            $isClassique = $formation?->isClassique() ?? true;
            $place = $dpeParcours->getEtatValidationPlace() ?? 'inconnu';

            $expected = $isClassique ? 'Validé CFVU' : 'Validé SES';
            $errors[] = $this->createError(
                'publication.maquettes.workflow_ineligible',
                'Les maquettes ne peuvent être publiées qu’après l’étape « %expected% » (état actuel : %state%).',
                ['%expected%' => $expected, '%state%' => $place]
            );
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * @return array{errors: ValidationError[], warnings: ValidationWarning[]}
     */
    private function validateLheoAndCompleteness(DpeParcours $dpeParcours): array
    {
        $errors = [];
        $warnings = [];

        $parcours = $this->getParcours($dpeParcours);
        $formation = $dpeParcours->getFormation() ?? $parcours?->getFormation();

        if (null === $parcours || null === $formation) {
            return ['errors' => $errors, 'warnings' => $warnings];
        }

        if (null === $formation->getNiveauEntree()) {
            $errors[] = $this->createError(
                'publication.lheo.niveau_entree_missing',
                'Le niveau d’entrée de la formation doit être défini pour générer le flux LHEO.'
            );
        }

        if (null === $formation->getNiveauSortie()) {
            $errors[] = $this->createError(
                'publication.lheo.niveau_sortie_missing',
                'Le niveau de sortie de la formation doit être défini pour générer le flux LHEO.'
            );
        }

        foreach ($this->lheoXml->checkTextValuesAreLongEnough($parcours) as $textError) {
            $warnings[] = $this->createWarning('publication.lheo.text_length', $textError);
        }

        if (0 === count($errors)) {
            libxml_clear_errors();
            try {
                if (false === $this->lheoXml->isValidLHEO($parcours)) {
                    $xmlErrors = libxml_get_errors();
                    if ([] === $xmlErrors) {
                        $errors[] = $this->createError(
                            'publication.lheo.invalid',
                            'Le flux LHEO du parcours ne respecte pas le schéma XSD.'
                        );
                    } else {
                        foreach ($xmlErrors as $xmlError) {
                            $errors[] = $this->createError(
                                'publication.lheo.schema_error',
                                $this->lheoXml->decodeErrorMessages(trim($xmlError->message))
                            );
                        }
                    }
                }
            } catch (\Throwable $exception) {
                $errors[] = $this->createError(
                    'publication.lheo.generation_failed',
                    'Erreur lors de la vérification LHEO : %error%',
                    ['%error%' => $exception->getMessage()]
                );
            } finally {
                libxml_clear_errors();
            }
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * @return array{errors: ValidationError[], warnings: ValidationWarning[]}
     */
    private function validateMaquetteState(DpeParcours $dpeParcours): array
    {
        $errors = [];
        $warnings = [];

        $parcours = $this->getParcours($dpeParcours);
        $formation = $dpeParcours->getFormation() ?? $parcours?->getFormation();
        if (null === $parcours) {
            return ['errors' => $errors, 'warnings' => $warnings];
        }

        $isClassique = $formation?->isClassique() ?? true;

        $ecSansMccc = 0;
        $totalEc = 0;
        foreach ($parcours->getSemestreParcours() as $semestreParcours) {
            $semestre = $semestreParcours->getSemestre();
            if (null === $semestre || $semestre->isNonDispense()) {
                continue;
            }

            foreach ($semestre->getUes() as $ue) {
                foreach ($ue->getElementConstitutifs() as $ec) {
                    $totalEc++;
                    $mcccs = $ec->getMcccs();
                    if (null === $mcccs || $mcccs->isEmpty()) {
                        $ecSansMccc++;
                    }
                }
            }
        }

        if ($totalEc > 0 && $ecSansMccc > 0) {
            if ($isClassique) {
                $errors[] = $this->createError(
                    'publication.maquettes.mccc_incomplete',
                    '%count% EC sur %total% n’ont pas de MCCC définies. Les MCCC doivent être complètes avant publication des maquettes.',
                    ['%count%' => $ecSansMccc, '%total%' => $totalEc]
                );
            } else {
                $warnings[] = $this->createWarning(
                    'publication.maquettes.mccc_incomplete',
                    '%count% EC sur %total% n’ont pas de MCCC définies.',
                    ['%count%' => $ecSansMccc, '%total%' => $totalEc]
                );
            }
        }

        $stats = $parcours->getEtatsFichesMatieres();
        if ($stats->nbFiches > 0) {
            if ($stats->nbFichesNonValidees > 0) {
                $message = '%count% fiches matières ne sont pas validées.';
                if ($isClassique) {
                    $errors[] = $this->createError('publication.maquettes.fiches_not_validated', $message, ['%count%' => $stats->nbFichesNonValidees]);
                } else {
                    $warnings[] = $this->createWarning('publication.maquettes.fiches_not_validated', $message, ['%count%' => $stats->nbFichesNonValidees]);
                }
            }

            if ($stats->nbFichesNonValideesSes > 0) {
                $message = '%count% fiches matières sont en attente de validation par le SES.';
                if ($isClassique) {
                    $errors[] = $this->createError('publication.maquettes.fiches_pending_ses', $message, ['%count%' => $stats->nbFichesNonValideesSes]);
                } else {
                    $warnings[] = $this->createWarning('publication.maquettes.fiches_pending_ses', $message, ['%count%' => $stats->nbFichesNonValideesSes]);
                }
            }
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }
}
