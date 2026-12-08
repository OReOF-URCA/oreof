<?php
/*
 * Copyright (c) 2025. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/EventSubscriber/DpeWorkflowSubscriber.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 03/10/2025 12:58
 */

namespace App\EventSubscriber;

use App\DTO\WorkFlowData;
use App\Notification\WorkflowNotifier;
use App\Workflow\RecipientResolver;
use App\Workflow\WorkflowNotificationCatalog;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\TransitionEvent;
use Symfony\Component\Workflow\WorkflowInterface;

class DpeWorkflowSubscriber implements EventSubscriberInterface
{
    public function __construct(
        #[Target('dpeParcours')]
        private readonly WorkflowInterface $dpeParcoursWorkflow,
        #[Target('dpeParcoursPublication')]
        private readonly WorkflowInterface $dpeParcoursPublicationWorkflow,
        #[Target('fiche')]
        private readonly WorkflowInterface $ficheWorkflow,
        #[Target('changeRf')]
        private readonly WorkflowInterface $changeRfWorkflow,
        #[Target('dpeFormation')]
        private readonly WorkflowInterface $dpeFormationWorkflow,
        private readonly WorkflowNotifier  $notifier,
        private readonly RecipientResolver $recipients,
        private readonly ?WorkflowNotificationCatalog $catalog = null,
        private readonly ?Security $security = null,
    )
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.dpeParcours.transition' => 'onTransition',
            'workflow.dpeParcoursPublication.transition' => 'onPublicationTransition',
            'workflow.fiche.transition' => 'onFicheTransition',
            'workflow.changeRf.transition' => 'onChangeRfTransition',
            'workflow.dpeFormation.transition' => 'onDpeFormationTransition',
        ];
    }

    public function onTransition(TransitionEvent $event): void
    {
        $this->notifyForWorkflow($event, $this->dpeParcoursWorkflow, 'dpeParcours');
    }

    public function onPublicationTransition(TransitionEvent $event): void
    {
        $this->notifyForWorkflow($event, $this->dpeParcoursPublicationWorkflow, 'dpeParcoursPublication');
    }

    public function onFicheTransition(TransitionEvent $event): void
    {
        $this->notifyForWorkflow($event, $this->ficheWorkflow, 'fiche');
    }

    public function onChangeRfTransition(TransitionEvent $event): void
    {
        $this->notifyForWorkflow($event, $this->changeRfWorkflow, 'changeRf');
    }

    public function onDpeFormationTransition(TransitionEvent $event): void
    {
        $this->notifyForWorkflow($event, $this->dpeFormationWorkflow, 'dpeFormation');
    }

    private function notifyForWorkflow(TransitionEvent $event, WorkflowInterface $workflow, string $workflowName): void
    {
        $subject = $event->getSubject();
        $data = new WorkFlowData($subject);
        $transition = $event->getTransition();
        if (null === $transition) {
            return;
        }

        $meta = $workflow->getMetadataStore()->getTransitionMetadata($transition);
        $eventKey = sprintf('workflow.%s.transition.%s', $workflowName, $transition->getName());

        $places = $event->getMarking()->getPlaces();
        $fromPlace = array_key_first($places);
        if (!is_string($fromPlace) || $fromPlace === '') {
            $froms = $transition->getFroms();
            $fromPlace = $froms[0] ?? null;
        }

        $rawContext = $this->normalizeEventContext($event->getContext());
        if (!isset($rawContext['actor']) && $this->security?->getUser() !== null) {
            $rawContext['actor'] = $this->security->getUser();
        }
        $resolved = $this->recipients->resolveRecipients($workflowName, $transition->getName(), $data);

        $titre = trim((string)$data->getTitre($meta));
        if ($titre === '') {
            $titre = $this->catalog?->resolveTransitionLabel($workflowName, $transition, $meta)
                ?? ucfirst(str_replace('_', ' ', $transition->getName()));
            if ($data->formation !== null && $data->formation->getDisplay() !== null) {
                $titre .= ' — ' . $data->formation->getDisplay();
            }
        }

        $context = [
            'subject' => '[ORéOF] ' . $titre,
            'data' => $data,
            'context' => $rawContext,
            'fromPlace' => $fromPlace,
            'directEmails' => $resolved['directEmails'] ?? [],
            'copies' => $resolved['copies'] ?? [],
        ];

        $this->notifier->notify($resolved['recipients'], $eventKey, $workflow->getName(), $context);
    }

    /**
     * Normalise les clés de contexte pour compatibilité avec les templates Twig existants (motif, dateCfvu, dateConseil...).
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function normalizeEventContext(array $context): array
    {
        if (!isset($context['motif']) && isset($context['argumentaire'])) {
            $context['motif'] = $context['argumentaire'];
        }
        if (!isset($context['dateCfvu']) && isset($context['date'])) {
            $context['dateCfvu'] = $context['date'];
        }
        if (!isset($context['dateConseil']) && isset($context['date'])) {
            $context['dateConseil'] = $context['date'];
        }

        return $context;
    }
}
