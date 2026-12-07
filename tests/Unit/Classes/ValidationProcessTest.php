<?php

declare(strict_types=1);

namespace App\Tests\Unit\Classes;

use App\Classes\ValidationProcess;
use App\Classes\ValidationPublicationProcess;
use App\Entity\DpeParcours;
use App\Entity\Formation;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ValidationProcessTest extends KernelTestCase
{
    public function testAllTransitionsHaveValidTypeAndMetadata(): void
    {
        self::bootKernel();
        $validationProcess = static::getContainer()->get(ValidationProcess::class);

        $dpeParcoursWorkflow = static::getContainer()->get('workflow.dpeParcours');
        $transitions = $dpeParcoursWorkflow->getDefinition()->getTransitions();

        foreach ($transitions as $transition) {
            $meta = $validationProcess->getMetaFromTransition($transition->getName());
            $this->assertArrayHasKey('type', $meta, sprintf('La transition "%s" doit avoir une clé "type"', $transition->getName()));
            $this->assertNotEmpty($meta['type'], sprintf('Le type de la transition "%s" ne doit pas être vide', $transition->getName()));
            $this->assertIsString($meta['type']);
        }
    }

    public function testOptionsForInitialisationStepContainValidType(): void
    {
        self::bootKernel();
        $validationProcess = static::getContainer()->get(ValidationProcess::class);

        $dpe = new DpeParcours();
        $dpe->setEtatValidation(['initialisation_dpe' => 1]);

        $options = $validationProcess->getOptionsForStep($dpe);

        $this->assertArrayHasKey('initialiser', $options);
        $this->assertArrayHasKey('metadata', $options['initialiser']);
        $this->assertNotEmpty($options['initialiser']['metadata']['type']);
        $this->assertSame('valider', $options['initialiser']['metadata']['type']);
    }

    public function testGetProcessAllForListeContainsAllPlaces(): void
    {
        self::bootKernel();
        $validationProcess = static::getContainer()->get(ValidationProcess::class);

        $processForListe = $validationProcess->getProcessForListe();
        $processAllForListe = $validationProcess->getProcessAllForListe();

        $this->assertNotEmpty($processForListe);
        $this->assertNotEmpty($processAllForListe);
        $this->assertGreaterThan(count($processForListe), count($processAllForListe));

        $this->assertContains('en_cours_redaction', $processAllForListe);
        $this->assertContains('tacite_reconduction', $processAllForListe);
        $this->assertContains('valide_cfvu', $processAllForListe);
        $this->assertContains('valide_sans_cfvu', $processAllForListe);
        $this->assertContains('valide_ses', $processAllForListe);
        $this->assertNotContains('publie', $processAllForListe);
        $this->assertNotContains('valide_a_publier', $processAllForListe);
    }

    public function testGetProcessAdaptsToClassiqueAndNonClassique(): void
    {
        self::bootKernel();
        $validationProcess = static::getContainer()->get(ValidationProcess::class);

        $classique = $validationProcess->getProcess(true);
        $this->assertArrayHasKey('soumis_cfvu', $classique);
        $this->assertArrayHasKey('valide_cfvu', $classique);
        $this->assertArrayNotHasKey('valide_ses', $classique);

        $nonClassique = $validationProcess->getProcess(false);
        $this->assertArrayHasKey('en_cours_redaction', $nonClassique);
        $this->assertArrayHasKey('soumis_central', $nonClassique);
        $this->assertArrayHasKey('valide_ses', $nonClassique);
        $this->assertArrayNotHasKey('soumis_parcours', $nonClassique);
        $this->assertArrayNotHasKey('soumis_cfvu', $nonClassique);
        $this->assertArrayNotHasKey('valide_cfvu', $nonClassique);

        $this->assertSame(
            ValidationProcess::ETAPES_CLASSIQUE,
            array_keys($validationProcess->getStepperProcess('classique')),
        );
        $this->assertSame(
            ValidationProcess::ETAPES_TACITE_RECONDUCTION,
            array_keys($validationProcess->getStepperProcess('tacite')),
        );
        $this->assertSame(
            ValidationProcess::ETAPES_SANS_CFVU,
            array_keys($validationProcess->getStepperProcess('sans_cfvu')),
        );
        $this->assertSame(
            ValidationProcess::ETAPES_NON_CLASSIQUE,
            array_keys($validationProcess->getStepperProcess('non_classique')),
        );
    }

    public function testValidationPublicationProcessMetadataAndOptions(): void
    {
        self::bootKernel();
        $pubProcess = static::getContainer()->get(ValidationPublicationProcess::class);
        $pubWorkflow = static::getContainer()->get('workflow.dpeParcoursPublication');

        foreach ($pubWorkflow->getDefinition()->getTransitions() as $transition) {
            $meta = $pubProcess->getMetaFromTransition($transition->getName());
            $this->assertArrayHasKey('type', $meta);
            $this->assertNotEmpty($meta['type']);
        }

        $stepper = $pubProcess->getProcess();
        $this->assertArrayHasKey('non_publie', $stepper);
        $this->assertArrayHasKey('a_publier_offre', $stepper);
        $this->assertArrayHasKey('publie_offre', $stepper);
        $this->assertArrayHasKey('a_publier_maquettes', $stepper);
        $this->assertArrayHasKey('publie_maquettes', $stepper);
        $this->assertArrayNotHasKey('a_republier_offre', $stepper);
        $this->assertArrayHasKey('a_republier_offre', $pubProcess->getProcessAll());

        $formation = new Formation();
        $formation->setClassique(true);
        $dpe = new DpeParcours();
        $dpe->setFormation($formation);
        $dpe->setEtatValidation(['valide_cfvu' => 1]);
        $dpe->setEtatPublication(['non_publie' => 1]);

        $options = $pubProcess->getOptionsForStep($dpe);
        $this->assertArrayHasKey('publier_offre', $options);
        $this->assertArrayHasKey('programmer_publication_offre', $options);
        $this->assertArrayHasKey('publier_maquettes', $options);
        $this->assertArrayHasKey('programmer_publication_maquettes', $options);
    }
}
