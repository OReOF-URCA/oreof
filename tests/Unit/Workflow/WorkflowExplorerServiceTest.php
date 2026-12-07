<?php

declare(strict_types=1);

namespace App\Tests\Unit\Workflow;

use App\Entity\DpeParcours;
use App\Workflow\Service\WorkflowExplorerService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Workflow\Definition;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;
use Symfony\Component\Workflow\Metadata\InMemoryMetadataStore;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\SupportStrategy\InstanceOfSupportStrategy;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

final class WorkflowExplorerServiceTest extends TestCase
{
    public function testExtractsTimelineMetadataForTransitionsAndEdges(): void
    {
        $tValiderTacite = new Transition('valider_tacite_composante', 'tacite_reconduction', 'valide_composante');
        $tReouvrirSansCfvu = new Transition('reouvrir_sans_cfvu', 'valide_cfvu', 'en_cours_redaction');
        $tReouvrirEtab = new Transition('reouvrir_etablissement', 'tacite_reconduction', 'en_cours_redaction');

        /** @var \SplObjectStorage<Transition, array> $transitionsMetadata */
        $transitionsMetadata = new \SplObjectStorage();
        $transitionsMetadata[$tValiderTacite] = [
            'titre' => 'Valider tacite composante',
            'type' => 'valider',
            'timeline_modules' => ['maquettes', 'mccc'],
            'hide_when_timeline_closed' => true,
        ];
        $transitionsMetadata[$tReouvrirSansCfvu] = [
            'titre' => 'Réouvrir sans CFVU',
            'type' => 'reouvrir',
            'timeline_modules' => ['descriptifs'],
        ];
        $transitionsMetadata[$tReouvrirEtab] = [
            'titre' => 'Réouvrir établissement',
            'type' => 'reouvrir',
        ];

        $metadataStore = new InMemoryMetadataStore(
            placesMetadata: [
                'tacite_reconduction' => ['label' => 'tacite_reconduction', 'isTimeline' => true],
                'valide_composante' => ['label' => 'valide_composante'],
                'valide_cfvu' => ['label' => 'valide_cfvu'],
                'en_cours_redaction' => ['label' => 'en_cours_redaction'],
            ],
            transitionsMetadata: $transitionsMetadata,
        );

        $definition = new Definition(
            ['tacite_reconduction', 'valide_composante', 'valide_cfvu', 'en_cours_redaction'],
            [$tValiderTacite, $tReouvrirSansCfvu, $tReouvrirEtab],
            ['tacite_reconduction'],
            $metadataStore,
        );

        $workflow = new Workflow($definition, new MethodMarkingStore(true, 'etatValidation'), null, 'dpeParcours');
        $registry = new Registry();
        $registry->addWorkflow($workflow, new InstanceOfSupportStrategy(DpeParcours::class));

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getClassMetadata')->willThrowException(new \RuntimeException('No DB in unit test'));

        $service = new WorkflowExplorerService($registry, new IdentityTranslator(), $em);
        $data = $service->getWorkflowData('dpeParcours');

        $transitionsByName = [];
        foreach ($data['transitions'] as $transition) {
            $transitionsByName[$transition['name']] = $transition;
        }

        self::assertSame(['maquettes', 'mccc'], $transitionsByName['valider_tacite_composante']['timelineModules']);
        self::assertNull($transitionsByName['valider_tacite_composante']['timelineFallback']);
        self::assertTrue($transitionsByName['valider_tacite_composante']['hideWhenTimelineClosed']);

        self::assertSame(['descriptifs'], $transitionsByName['reouvrir_sans_cfvu']['timelineModules']);
        self::assertNull($transitionsByName['reouvrir_sans_cfvu']['timelineFallback']);
        self::assertFalse($transitionsByName['reouvrir_sans_cfvu']['hideWhenTimelineClosed']);

        self::assertSame([], $transitionsByName['reouvrir_etablissement']['timelineModules']);
        self::assertSame('dpe', $transitionsByName['reouvrir_etablissement']['timelineFallback']);
        self::assertFalse($transitionsByName['reouvrir_etablissement']['hideWhenTimelineClosed']);

        $edgesByName = [];
        foreach ($data['cytoscapeElements']['edges'] as $edge) {
            $edgesByName[$edge['data']['name']] = $edge['data'];
        }

        self::assertSame('Valider tacite composante', $edgesByName['valider_tacite_composante']['label']);
        self::assertSame("Valider tacite composante\n🕒 maquettes, mccc", $edgesByName['valider_tacite_composante']['graphLabel']);
        self::assertSame("Réouvrir établissement\n🕒 dpe", $edgesByName['reouvrir_etablissement']['graphLabel']);
    }
}
