<?php

declare(strict_types=1);

namespace App\Tests\Workflow;

use App\Form\ChangeRfValidationType;
use App\Workflow\Bulk\BulkWorkflowManager;
use App\Workflow\Form\MetaDrivenFormFactory;
use App\Workflow\Metadata\WorkflowMetaMapper;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;

final class BulkWorkflowConfigurationTest extends KernelTestCase
{
    public function testTheThreeBusinessWorkflowsAreSupported(): void
    {
        self::bootKernel();
        $manager = self::getContainer()->get(BulkWorkflowManager::class);
        self::assertInstanceOf(BulkWorkflowManager::class, $manager);

        self::assertTrue($manager->supports(BulkWorkflowManager::DPE_PARCOURS));
        self::assertTrue($manager->supports(BulkWorkflowManager::DPE_PARCOURS_PUBLICATION));
        self::assertTrue($manager->supports(BulkWorkflowManager::FICHE));
        self::assertTrue($manager->supports(BulkWorkflowManager::CHANGE_RF));
        self::assertFalse($manager->supports('dpeFormation'));
    }

    public function testMetadataComesFromEachSymfonyWorkflow(): void
    {
        self::bootKernel();
        $manager = self::getContainer()->get(BulkWorkflowManager::class);

        self::assertSame(
            'valider',
            $manager->transitionMetadata(BulkWorkflowManager::DPE_PARCOURS, 'valider_parcours')['type'] ?? null,
        );
        self::assertSame(
            'valider',
            $manager->transitionMetadata(BulkWorkflowManager::DPE_PARCOURS_PUBLICATION, 'publier_offre')['type'] ?? null,
        );
        self::assertSame(
            'valider',
            $manager->transitionMetadata(BulkWorkflowManager::FICHE, 'valider_fiche_compo')['type'] ?? null,
        );
        self::assertSame(
            ChangeRfValidationType::class,
            $manager->transitionMetadata(BulkWorkflowManager::CHANGE_RF, 'valider_ses')['form']['type'] ?? null,
        );
    }

    public function testTheSharedRouteAcceptsEverySupportedWorkflow(): void
    {
        self::bootKernel();
        $router = self::getContainer()->get(RouterInterface::class);

        self::assertSame(
            '/workflow/bulk/fiche/valider_fiche_ses',
            $router->generate('workflow_bulk_apply', [
                'workflowName' => BulkWorkflowManager::FICHE,
                'transition' => 'valider_fiche_ses',
            ]),
        );
    }

    public function testChangeRfUsesTheSharedFormFactoryWithItsMetadata(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $manager = $container->get(BulkWorkflowManager::class);
        $mapper = $container->get(WorkflowMetaMapper::class);
        $formFactory = $container->get(MetaDrivenFormFactory::class);

        $metadata = $manager->transitionMetadata(BulkWorkflowManager::CHANGE_RF, 'valider_conseil');
        $mappedMetadata = $mapper->fromArray($metadata);
        self::assertNotNull($mappedMetadata->form);

        $form = $formFactory->create(
            $mappedMetadata->form,
            'valider_conseil',
            $manager->formOptions(BulkWorkflowManager::CHANGE_RF, 'valider_conseil', $metadata),
        );

        self::assertTrue($form->has('date'));
        self::assertTrue($form->has('file'));
        self::assertTrue($form->has('laisserPasser'));
        self::assertFalse($form->has('demandes'));
    }

    public function testTheBulkControllerAcceptsCurrentAndLegacySelectionParameters(): void
    {
        $controller = new \ReflectionClass(\App\Controller\WorkflowBulkController::class);
        $method = $controller->getMethod('selectedIds');
        $instance = $controller->newInstanceWithoutConstructor();

        foreach (['ids', 'parcours', 'fiches', 'demandes'] as $parameter) {
            $request = new Request([$parameter => ['12', '24', '12']]);
            self::assertSame([12, 24], $method->invoke($instance, $request), $parameter);

            $postRequest = new Request([], [$parameter => '12,24,12']);
            $postRequest->setMethod('POST');
            self::assertSame([12, 24], $method->invoke($instance, $postRequest), $parameter.' POST');
        }
    }

    public function testTimelineRestrictionOnValiderTaciteComposante(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        /** @var \Doctrine\ORM\EntityManagerInterface $em */
        $em = $container->get('doctrine.orm.entity_manager');
        /** @var BulkWorkflowManager $manager */
        $manager = $container->get(BulkWorkflowManager::class);

        $meta = $manager->transitionMetadata(BulkWorkflowManager::DPE_PARCOURS, 'valider_tacite_composante');
        self::assertTrue($meta['hide_when_timeline_closed'] ?? false);
        self::assertSame(['maquettes', 'mccc'], $meta['timeline_modules'] ?? null);

        $campagne = (new \App\Entity\CampagneCollecte())
            ->setLibelle('Campagne Bulk Test')
            ->setAnnee(2098)
            ->setCodeApogee('T')
            ->setDefaut(false);

        $stepDescriptifs = (new \App\Entity\TimelineDate())
            ->setLibelle('Phase Descriptifs Test')
            ->setIcone('ph:calendar')
            ->setInTimeline(true)
            ->setIsCfvu(false)
            ->setDateDebut((new \DateTime('-1 day')))
            ->setDate((new \DateTime('+1 day')))
            ->setModulesActifs([\App\Enums\CampagneModuleEnum::DESCRIPTIFS]);
        $campagne->addTimelineDate($stepDescriptifs);

        $typeDiplome = $em->getRepository(\App\Entity\TypeDiplome::class)->findOneBy([]);
        self::assertNotNull($typeDiplome, 'Un TypeDiplome est requis dans la base de test.');

        $formation = (new \App\Entity\Formation())
            ->setClassique(true)
            ->setTypeDiplome($typeDiplome);
        $parcours = (new \App\Entity\Parcours())
            ->setLibelle('Parcours Bulk Test')
            ->setFormation($formation);
        $dpe = (new \App\Entity\DpeParcours())
            ->setCampagneCollecte($campagne)
            ->setFormation($formation)
            ->setParcours($parcours)
            ->setEtatValidation(['tacite_reconduction' => 1]);

        $actor = $em->getRepository(\App\Entity\User::class)->findOneBy(['username' => 'bulk-test-admin']);
        $createdActor = false;
        if (!$actor instanceof \App\Entity\User) {
            $actor = (new \App\Entity\User())
                ->setUsername('bulk-test-admin')
                ->setEmail('bulk-test@univ-test.fr')
                ->setRoles(['ROLE_ADMIN']);
            $actor->setNom('Test');
            $actor->setPrenom('Bulk');
            $em->persist($actor);
            $createdActor = true;
        }

        $em->persist($campagne);
        $em->persist($formation);
        $em->persist($parcours);
        $em->persist($dpe);
        $em->flush();

        try {
            $dpeId = $dpe->getId();
            self::assertNotNull($dpeId);

            // Phase 1 : maquettes/mccc fermés -> bloqué
            $blockingReason = $manager->getTimelineBlockingReason(
                BulkWorkflowManager::DPE_PARCOURS,
                'valider_tacite_composante',
                [$dpeId],
            );
            self::assertNotNull($blockingReason);

            $result = $manager->execute(
                BulkWorkflowManager::DPE_PARCOURS,
                'valider_tacite_composante',
                [$dpeId],
                [],
                $actor,
                new Request(),
            );
            self::assertSame(0, $result->processedCount());
            self::assertSame(1, $result->rejectedCount());
            self::assertSame(['tacite_reconduction' => 1], $dpe->getEtatValidation());

            // Phase 2 : ouverture maquettes -> autorisé
            $stepMaquettes = (new \App\Entity\TimelineDate())
                ->setLibelle('Phase Maquettes Test')
                ->setIcone('ph:calendar')
                ->setInTimeline(true)
                ->setIsCfvu(false)
                ->setDateDebut((new \DateTime('-1 day')))
                ->setDate((new \DateTime('+1 day')))
                ->setModulesActifs([\App\Enums\CampagneModuleEnum::MAQUETTES]);
            $campagne->addTimelineDate($stepMaquettes);
            $em->persist($stepMaquettes);
            $em->flush();

            self::assertNull($manager->getTimelineBlockingReason(
                BulkWorkflowManager::DPE_PARCOURS,
                'valider_tacite_composante',
                [$dpeId],
            ));

            $resultPhase2 = $manager->execute(
                BulkWorkflowManager::DPE_PARCOURS,
                'valider_tacite_composante',
                [$dpeId],
                [],
                $actor,
                new Request(),
            );
            self::assertSame(1, $resultPhase2->processedCount());
            self::assertSame(0, $resultPhase2->rejectedCount());
            self::assertSame('soumis_central', $dpe->getEtatValidationPlace());
        } finally {
            $em->clear();
            if ($parcours->getId() !== null) {
                $historiques = $em->getRepository(\App\Entity\HistoriqueParcours::class)->findBy(['parcours' => $parcours->getId()]);
                foreach ($historiques as $historique) {
                    $em->remove($historique);
                }
                $em->flush();
            }
            $toRemove = [
                \App\Entity\DpeParcours::class => $dpe->getId(),
                \App\Entity\Parcours::class => $parcours->getId(),
                \App\Entity\Formation::class => $formation->getId(),
                \App\Entity\CampagneCollecte::class => $campagne->getId(),
            ];
            if ($createdActor) {
                $toRemove[\App\Entity\User::class] = $actor->getId();
            }
            foreach ($toRemove as $class => $id) {
                if ($id !== null && ($entity = $em->find($class, $id)) !== null) {
                    $em->remove($entity);
                }
            }
            $em->flush();
        }
    }
}
