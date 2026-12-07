<?php

declare(strict_types=1);

namespace App\Classes;

use App\Entity\DpeParcours;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Workflow\WorkflowInterface;

final class ValidationPublicationProcess extends AbstractValidationProcess
{
    private readonly OptionsResolver $placeMetaResolver;
    private readonly OptionsResolver $transitionMetaResolver;

    public function __construct(
        #[Target('dpeParcoursPublication')]
        private readonly WorkflowInterface $dpeParcoursPublicationWorkflow,
    )
    {
        $this->placeMetaResolver = $this->createPlaceMetaResolver();
        $this->transitionMetaResolver = $this->createTransitionMetaResolver();

        $places = $this->dpeParcoursPublicationWorkflow->getDefinition()->getPlaces();
        $data = [];
        $dataAll = [];
        foreach ($places as $place) {
            $meta = $this->normalizePlaceMeta(
                $this->dpeParcoursPublicationWorkflow->getMetadataStore()->getPlaceMetadata($place),
                $place,
                $this->placeMetaResolver
            );
            if (($meta['process'] ?? false) === true) {
                $data[$place] = $meta;
            }

            $dataAll[$place] = $meta;
        }

        $this->transitionsAll = [];
        foreach ($this->dpeParcoursPublicationWorkflow->getDefinition()->getTransitions() as $trans) {
            $this->transitionsAll[$trans->getName()] = $trans;
        }

        $this->processAll = $dataAll;
        $this->process = $data;
    }

    public function getMetaFromTransition(string $transition): array
    {
        foreach ($this->dpeParcoursPublicationWorkflow->getDefinition()->getTransitions() as $trans) {
            if ($trans->getName() === $transition) {
                return $this->normalizeTransitionMeta(
                    $this->dpeParcoursPublicationWorkflow->getMetadataStore()->getTransitionMetadata($trans),
                    $trans->getName(),
                    $this->transitionMetaResolver
                );
            }
        }

        return [];
    }

    public function getOptionsForStep(DpeParcours $dpeParcours): array
    {
        $enabled = [];
        foreach ($this->dpeParcoursPublicationWorkflow->getDefinition()->getTransitions() as $t) {
            if ($this->dpeParcoursPublicationWorkflow->can($dpeParcours, $t->getName())) {
                $enabled[] = $t;
            }
        }

        $options = [];
        foreach ($enabled as $trans) {
            $meta = $this->normalizeTransitionMeta(
                $this->dpeParcoursPublicationWorkflow->getMetadataStore()->getTransitionMetadata($trans),
                $trans->getName(),
                $this->transitionMetaResolver
            );
            $name = $trans->getName();
            $options[$name] = [
                'label' => $meta['label'],
                'metadata' => $meta,
            ];
        }

        return $options;
    }
}
