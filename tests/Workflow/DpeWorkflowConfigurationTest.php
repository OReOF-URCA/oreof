<?php

declare(strict_types=1);

namespace App\Tests\Workflow;

use App\Form\Workflow\ArgumentaireDateType;
use App\Form\Workflow\ArgumentaireType;
use Dannebicque\WorkflowOperationsBundle\Operation\WorkflowOperationFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\WorkflowInterface;

final class DpeWorkflowConfigurationTest extends KernelTestCase
{
    public function testEveryTransitionUsesTheDpeOperationVoter(): void
    {
        self::bootKernel();
        $factory = new WorkflowOperationFactory();

        foreach (['workflow.dpeParcours', 'workflow.dpeParcoursPublication'] as $serviceId) {
            $workflow = self::getContainer()->get($serviceId);
            self::assertInstanceOf(WorkflowInterface::class, $workflow);

            foreach ($workflow->getDefinition()->getTransitions() as $transition) {
                $operation = $factory->create($workflow, $transition->getName());

                self::assertSame(
                    'DPE_WORKFLOW_TRANSITION',
                    $operation->metadata['authorization']['attribute'] ?? null,
                    sprintf('La transition %s (%s) ne déclare pas le voter DPE.', $transition->getName(), $serviceId),
                );
                self::assertSame('operation', $operation->metadata['authorization']['subject'] ?? null);
            }
        }
    }

    public function testEveryReserveTransitionCollectsAndAliasesAnArgumentaire(): void
    {
        self::bootKernel();

        foreach (['workflow.dpeParcours', 'workflow.dpeParcoursPublication'] as $serviceId) {
            $workflow = self::getContainer()->get($serviceId);
            self::assertInstanceOf(WorkflowInterface::class, $workflow);

            foreach ($workflow->getDefinition()->getTransitions() as $transition) {
                $metadata = $workflow->getMetadataStore()->getTransitionMetadata($transition);
                if ('reserver' !== ($metadata['type'] ?? null)) {
                    continue;
                }

                self::assertContains(
                    $metadata['form']['type'] ?? null,
                    [ArgumentaireType::class, ArgumentaireDateType::class],
                    sprintf('La transition %s (%s) ne collecte pas son argumentaire.', $transition->getName(), $serviceId),
                );
                self::assertSame(
                    'motif',
                    $metadata['context']['aliases']['argumentaire'] ?? null,
                    sprintf('La transition %s (%s) ne normalise pas son argumentaire en motif.', $transition->getName(), $serviceId),
                );
            }
        }
    }

    public function testNonClassiqueParcoursWorkflowCycle(): void
    {
        self::bootKernel();
        /** @var WorkflowInterface $workflow */
        $workflow = self::getContainer()->get('workflow.dpeParcours');

        $places = $workflow->getDefinition()->getPlaces();
        self::assertArrayNotHasKey('valide_a_publier', $places);
        self::assertArrayNotHasKey('publie', $places);

        $formationNonClassique = new \App\Entity\Formation();
        $formationNonClassique->setClassique(false);

        $parcoursNonClassique = new \App\Entity\Parcours();
        $parcoursNonClassique->setLibelle('Parcours DU');
        $parcoursNonClassique->setFormation($formationNonClassique);

        $dpeNonClassique = new \App\Entity\DpeParcours();
        $dpeNonClassique->setFormation($formationNonClassique);
        $dpeNonClassique->setParcours($parcoursNonClassique);

        // 1. État en_cours_redaction : seulement transmettre_ses_etablissement (pas valider_parcours)
        $dpeNonClassique->setEtatValidation(['en_cours_redaction' => 1]);
        self::assertTrue($workflow->can($dpeNonClassique, 'transmettre_ses_etablissement'));
        self::assertFalse($workflow->can($dpeNonClassique, 'valider_parcours'));

        // 2. État soumis_central : valider_ses_etablissement & reserver_ses_etablissement
        $dpeNonClassique->setEtatValidation(['soumis_central' => 1]);
        self::assertTrue($workflow->can($dpeNonClassique, 'valider_ses_etablissement'));
        self::assertTrue($workflow->can($dpeNonClassique, 'reserver_ses_etablissement'));
        self::assertFalse($workflow->can($dpeNonClassique, 'valider_central'));
        self::assertFalse($workflow->can($dpeNonClassique, 'reserver_central'));

        // 3. État valide_ses : reouvrir_etablissement & relancer_annee autorisés, pas les réouvertures classiques
        $dpeNonClassique->setEtatValidation(['valide_ses' => 1]);
        self::assertTrue($workflow->can($dpeNonClassique, 'reouvrir_etablissement'));
        self::assertTrue($workflow->can($dpeNonClassique, 'relancer_annee'));
        self::assertFalse($workflow->can($dpeNonClassique, 'reouvrir_sans_cfvu'));
        self::assertFalse($workflow->can($dpeNonClassique, 'reouvrir_mccc'));

        // 4. État historique valide_cfvu et tacite_reconduction sur non-classique : reouvrir_etablissement autorisé
        $dpeNonClassique->setEtatValidation(['valide_cfvu' => 1]);
        self::assertTrue($workflow->can($dpeNonClassique, 'reouvrir_etablissement'));
        self::assertFalse($workflow->can($dpeNonClassique, 'reouvrir_mccc'));

        $dpeNonClassique->setEtatValidation(['tacite_reconduction' => 1]);
        self::assertTrue($workflow->can($dpeNonClassique, 'reouvrir_etablissement'));
        self::assertFalse($workflow->can($dpeNonClassique, 'valider_tacite_composante'));

        // Parcours classique inverse
        $formationClassique = new \App\Entity\Formation();
        $formationClassique->setClassique(true);

        $parcoursClassique = new \App\Entity\Parcours();
        $parcoursClassique->setLibelle('Parcours Master');
        $parcoursClassique->setFormation($formationClassique);

        $dpeClassique = new \App\Entity\DpeParcours();
        $dpeClassique->setFormation($formationClassique);
        $dpeClassique->setParcours($parcoursClassique);

        // en_cours_redaction classique
        $dpeClassique->setEtatValidation(['en_cours_redaction' => 1]);
        self::assertTrue($workflow->can($dpeClassique, 'valider_parcours'));
        self::assertFalse($workflow->can($dpeClassique, 'transmettre_ses_etablissement'));

        // soumis_central classique
        $dpeClassique->setEtatValidation(['soumis_central' => 1]);
        self::assertTrue($workflow->can($dpeClassique, 'valider_central'));
        self::assertTrue($workflow->can($dpeClassique, 'reserver_central'));
        self::assertFalse($workflow->can($dpeClassique, 'valider_ses_etablissement'));
        self::assertFalse($workflow->can($dpeClassique, 'reserver_ses_etablissement'));

        // valide_cfvu classique
        $dpeClassique->setEtatValidation(['valide_cfvu' => 1]);
        self::assertFalse($workflow->can($dpeClassique, 'reouvrir_etablissement'));
        self::assertTrue($workflow->can($dpeClassique, 'reouvrir_sans_cfvu'));
        self::assertTrue($workflow->can($dpeClassique, 'reouvrir_mccc'));
        self::assertTrue($workflow->can($dpeClassique, 'relancer_annee'));

        // valide_sans_cfvu classique : validation obligatoire vers soumis_central en phase 2 + réouvertures
        $dpeClassique->setEtatValidation(['valide_sans_cfvu' => 1]);
        self::assertTrue($workflow->can($dpeClassique, 'valider_tacite_composante'));
        self::assertTrue($workflow->can($dpeClassique, 'reouvrir_sans_cfvu'));
        self::assertTrue($workflow->can($dpeClassique, 'reouvrir_mccc'));

        // tacite_reconduction classique
        $dpeClassique->setEtatValidation(['tacite_reconduction' => 1]);
        self::assertTrue($workflow->can($dpeClassique, 'valider_tacite_composante'));
        self::assertTrue($workflow->can($dpeClassique, 'reouvrir_tacite_mccc'));
        self::assertTrue($workflow->can($dpeClassique, 'reouvrir_tacite_sans_cfvu'));
        self::assertFalse($workflow->can($dpeClassique, 'reouvrir_etablissement'));

        $validerTaciteTransitions = array_values(array_filter(
            $workflow->getDefinition()->getTransitions(),
            static fn($t): bool => 'valider_tacite_composante' === $t->getName(),
        ));
        self::assertCount(2, $validerTaciteTransitions);
        foreach ($validerTaciteTransitions as $transition) {
            $meta = $workflow->getMetadataStore()->getTransitionMetadata($transition);
            self::assertSame(['maquettes', 'mccc'], $meta['timeline_modules'] ?? null);
            self::assertTrue($meta['hide_when_timeline_closed'] ?? false);
        }
    }

    public function testPublicationWorkflowGuardsAndTransitions(): void
    {
        self::bootKernel();
        /** @var WorkflowInterface $pubWorkflow */
        $pubWorkflow = self::getContainer()->get('workflow.dpeParcoursPublication');

        $formationClassique = new \App\Entity\Formation();
        $formationClassique->setClassique(true);

        $dpe = new \App\Entity\DpeParcours();
        $dpe->setFormation($formationClassique);
        $dpe->setEtatPublication(['non_publie' => 1]);

        // En cours de rédaction : ni offre ni maquettes publiables
        $dpe->setEtatValidation(['en_cours_redaction' => 1]);
        self::assertFalse($pubWorkflow->can($dpe, 'programmer_publication_offre'));
        self::assertFalse($pubWorkflow->can($dpe, 'publier_offre'));
        self::assertFalse($pubWorkflow->can($dpe, 'programmer_publication_maquettes'));
        self::assertFalse($pubWorkflow->can($dpe, 'publier_maquettes'));

        // Tacite reconduction ou valide_sans_cfvu : offre publiable, maquettes bloquées
        foreach (['tacite_reconduction', 'valide_sans_cfvu'] as $state) {
            $dpe->setEtatValidation([$state => 1]);
            self::assertTrue($pubWorkflow->can($dpe, 'programmer_publication_offre'));
            self::assertTrue($pubWorkflow->can($dpe, 'publier_offre'));
            self::assertFalse($pubWorkflow->can($dpe, 'programmer_publication_maquettes'));
            self::assertFalse($pubWorkflow->can($dpe, 'publier_maquettes'));
        }

        // Validé CFVU : offre et maquettes publiables
        $dpe->setEtatValidation(['valide_cfvu' => 1]);
        self::assertTrue($pubWorkflow->can($dpe, 'programmer_publication_offre'));
        self::assertTrue($pubWorkflow->can($dpe, 'publier_offre'));
        self::assertTrue($pubWorkflow->can($dpe, 'programmer_publication_maquettes'));
        self::assertTrue($pubWorkflow->can($dpe, 'publier_maquettes'));

        // Annulation maquettes programmées : dépend de datePublicationOffre
        $dpe->setEtatPublication(['a_publier_maquettes' => 1]);
        $dpe->setDatePublicationOffre(null);
        self::assertTrue($pubWorkflow->can($dpe, 'annuler_publication_maquettes_non_publie'));
        self::assertFalse($pubWorkflow->can($dpe, 'annuler_publication_maquettes'));

        $dpe->setDatePublicationOffre(new \DateTime('2026-09-01'));
        self::assertTrue($pubWorkflow->can($dpe, 'annuler_publication_maquettes'));
        self::assertFalse($pubWorkflow->can($dpe, 'annuler_publication_maquettes_non_publie'));

        // Non classique en valide_ses : offre et maquettes publiables
        $formationNonClassique = new \App\Entity\Formation();
        $formationNonClassique->setClassique(false);
        $dpeNc = new \App\Entity\DpeParcours();
        $dpeNc->setFormation($formationNonClassique);
        $dpeNc->setEtatValidation(['valide_ses' => 1]);
        $dpeNc->setEtatPublication(['non_publie' => 1]);

        self::assertTrue($pubWorkflow->can($dpeNc, 'publier_offre'));
        self::assertTrue($pubWorkflow->can($dpeNc, 'publier_maquettes'));
    }
}
