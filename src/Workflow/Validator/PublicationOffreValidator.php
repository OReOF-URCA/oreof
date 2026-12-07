<?php

declare(strict_types=1);

namespace App\Workflow\Validator;

use App\Entity\DpeParcours;
use App\Service\LheoXMLv2;
use App\TypeDiplome\TypeDiplomeResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Validator pour la publication intermédiaire de l'offre (step: publication_offre).
 *
 * Contrôle :
 * - L'éligibilité dans le workflow administratif (tacite_reconduction, valide_sans_cfvu, valide_cfvu ou valide_ses)
 * - Les données minimales requises et la conformité LHEO / complétude
 */
#[AutoconfigureTag('workflow.validator')]
final class PublicationOffreValidator extends AbstractStepValidator
{
    private const STEP_CODE = 'publication_offre';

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
        $checks[] = ValidationCheck::fromResult('eligibility', 'État du workflow administratif compatible avec la publication de l’offre', $eligibilityValidation);
        $errors = array_merge($errors, $eligibilityValidation['errors']);
        $warnings = array_merge($warnings, $eligibilityValidation['warnings']);

        if (count($errors) > 0) {
            return ValidationResult::failure($errors, $warnings, $checks);
        }

        $lheoValidation = $this->validateLheoAndCompleteness($dpeParcours);
        $checks[] = ValidationCheck::fromResult('lheo', 'Conformité LHEO et complétude des champs', $lheoValidation);
        $errors = array_merge($errors, $lheoValidation['errors']);
        $warnings = array_merge($warnings, $lheoValidation['warnings']);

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

        if (!$dpeParcours->isEligiblePublicationOffre()) {
            $place = $dpeParcours->getEtatValidationPlace() ?? 'inconnu';
            $errors[] = $this->createError(
                'publication.offre.workflow_ineligible',
                'Le parcours doit être en état « Tacite reconduction », « Validé sans CFVU », « Validé CFVU » ou « Validé SES » pour publier l’offre (état actuel : %state%).',
                ['%state%' => $place]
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

        $percentage = $this->getRemplissagePercentage($dpeParcours);
        if ($parcours->getRemplissage()->total > 0 && $percentage < 100) {
            $warnings[] = $this->createWarning(
                'publication.completeness.partial',
                'Le taux de complétude du parcours est de %current%%.',
                ['%current%' => round($percentage, 1)]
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
}
