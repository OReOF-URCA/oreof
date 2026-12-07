<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\ChangeRf;
use App\Entity\DpeFormation;
use App\Entity\DpeParcours;
use App\Entity\FicheMatiere;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class WorkflowNotificationCatalog
{
    public const RECIPIENT_EMAIL_OREOF = 'EMAIL_OREOF';
    public const RECIPIENT_EMAIL_CENTRAL = 'EMAIL_CENTRAL';
    public const RECIPIENT_CHANGE_RF_ANCIEN = 'CHANGE_RF_ANCIEN';
    public const RECIPIENT_CHANGE_RF_NOUVEAU = 'CHANGE_RF_NOUVEAU';

    /**
     * @var array<string, array{label: string, entity: class-string, icon: string, description: string}>
     */
    public const WORKFLOWS = [
        'dpeParcours' => [
            'label' => 'Parcours DPE (validation)',
            'entity' => DpeParcours::class,
            'icon' => 'ph:tree-structure',
            'description' => 'Validation administrative des maquettes et parcours de formation (DPE).',
        ],
        'dpeParcoursPublication' => [
            'label' => 'Parcours DPE (publication)',
            'entity' => DpeParcours::class,
            'icon' => 'flowbite:bullhorn-outline',
            'description' => 'Publication de l’offre et des maquettes de parcours (admin).',
        ],
        'fiche' => [
            'label' => 'Fiches matières',
            'entity' => FicheMatiere::class,
            'icon' => 'ph:list-checks-fill',
            'description' => 'Validation des fiches matières et éléments constitutifs.',
        ],
        'changeRf' => [
            'label' => 'Changement de RF',
            'entity' => ChangeRf::class,
            'icon' => 'mdi:people-check',
            'description' => 'Demandes de changement de responsable de formation.',
        ],
        'dpeFormation' => [
            'label' => 'Formation DPE',
            'entity' => DpeFormation::class,
            'icon' => 'flowbite:school-check-alt-outline',
            'description' => 'Validation globale de la formation.',
        ],
    ];

    public function __construct(
        private readonly Registry             $registry,
        private readonly ?TranslatorInterface $translator = null,
    )
    {
    }

    /**
     * @return array<string, string>
     */
    public static function getSpecialRecipientOptions(?string $workflowName = null): array
    {
        $options = [
            self::RECIPIENT_EMAIL_OREOF => 'Adresse ORéOF (établissement)',
            self::RECIPIENT_EMAIL_CENTRAL => 'Adresse centrale CFVU (établissement)',
        ];

        if ($workflowName === null || $workflowName === 'changeRf') {
            $options[self::RECIPIENT_CHANGE_RF_ANCIEN] = 'Ancien responsable (Changement RF)';
            $options[self::RECIPIENT_CHANGE_RF_NOUVEAU] = 'Nouveau responsable (Changement RF)';
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function getSpecialCopyOptions(): array
    {
        return [
            self::RECIPIENT_EMAIL_OREOF => 'Copie ORéOF (établissement)',
            self::RECIPIENT_EMAIL_CENTRAL => 'Copie centrale CFVU (établissement)',
        ];
    }

    public static function normalizeWorkflowName(string $workflowName): string
    {
        return $workflowName === 'rf' ? 'changeRf' : $workflowName;
    }

    public function getWorkflow(string $workflowName): ?WorkflowInterface
    {
        $normalized = self::normalizeWorkflowName($workflowName);
        if (!isset(self::WORKFLOWS[$normalized])) {
            return null;
        }

        $entityClass = self::WORKFLOWS[$normalized]['entity'];

        try {
            return $this->registry->get(new $entityClass(), $normalized);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Retourne les transitions uniques (dédoublonnées par nom de transition) pour chaque workflow.
     *
     * @return array<string, array{
     *     name: string,
     *     label: string,
     *     icon: string,
     *     description: string,
     *     transitions: array<string, array{key: string, name: string, label: string, froms: list<string>, tos: list<string>}>
     * }>
     */
    public function getWorkflowsWithTransitions(): array
    {
        $out = [];

        foreach (self::WORKFLOWS as $wfName => $config) {
            $wf = $this->getWorkflow($wfName);
            if ($wf === null) {
                continue;
            }

            $transitions = [];
            $definition = $wf->getDefinition();
            $metadataStore = $wf->getMetadataStore();

            foreach ($definition->getTransitions() as $transition) {
                $tName = $transition->getName();
                $meta = $metadataStore->getTransitionMetadata($transition);
                $froms = array_values(array_map('strval', $transition->getFroms()));
                $tos = array_values(array_map('strval', $transition->getTos()));

                if (isset($transitions[$tName])) {
                    $transitions[$tName]['froms'] = array_values(array_unique(array_merge($transitions[$tName]['froms'], $froms)));
                    $transitions[$tName]['tos'] = array_values(array_unique(array_merge($transitions[$tName]['tos'], $tos)));
                    continue;
                }

                $transitions[$tName] = [
                    'key' => $wfName . '_' . $tName,
                    'name' => $tName,
                    'label' => $this->resolveTransitionLabel($wfName, $transition, $meta),
                    'froms' => $froms,
                    'tos' => $tos,
                ];
            }

            $out[$wfName] = [
                'name' => $wfName,
                'label' => $config['label'],
                'icon' => $config['icon'],
                'description' => $config['description'],
                'transitions' => $transitions,
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function resolveTransitionLabel(string $wfName, Transition $transition, array $meta): string
    {
        $name = $transition->getName();

        if (!empty($meta['label'])) {
            $label = (string)$meta['label'];
            if ($this->translator !== null) {
                $translated = $this->translator->trans($label, [], 'process');
                if ($translated !== $label) {
                    return $translated;
                }
                $translated = $this->translator->trans($label);
                if ($translated !== $label) {
                    return $translated;
                }
            }

            return $label;
        }

        if ($this->translator !== null) {
            foreach (['workflow.' . $name . '.menu.label', 'btn.validation.parcours.' . $name] as $key) {
                $translated = $this->translator->trans($key, [], 'process');
                if ($translated !== $key) {
                    return $translated;
                }
            }
        }

        if (!empty($meta['titre'])) {
            $clean = trim(str_replace(['%%s', '%s'], '', (string)$meta['titre']));
            if ($clean !== '') {
                return $clean;
            }
        }

        if ($this->translator !== null) {
            $notifKey = 'notif.' . $wfName . '.' . $name;
            $transNotif = $this->translator->trans($notifKey, [], 'notif');
            if ($transNotif !== $notifKey) {
                return $transNotif;
            }
        }

        return ucfirst(str_replace('_', ' ', $name));
    }

    public function resolveTransitionLabelByName(string $wfName, string $transitionName): ?string
    {
        $wf = $this->getWorkflow($wfName);
        if ($wf === null) {
            return null;
        }

        $metadataStore = $wf->getMetadataStore();
        foreach ($wf->getDefinition()->getTransitions() as $transition) {
            if ($transition->getName() === $transitionName) {
                return $this->resolveTransitionLabel($wfName, $transition, $metadataStore->getTransitionMetadata($transition));
            }
        }

        return null;
    }
}
