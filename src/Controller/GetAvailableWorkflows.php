<?php
/*
 * Copyright (c) 2025. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Controller/GetAvailableWorkflows.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 12/10/2025 08:20
 */

namespace App\Controller;

use App\Workflow\WorkflowNotificationCatalog;

class GetAvailableWorkflows
{
    public function __construct(
        private readonly WorkflowNotificationCatalog $catalog,
    )
    {
    }

    /**
     * Retourne les clés fonctionnelles <workflow>_<transition> groupées par workflow.
     *
     * @return array<string, array<string, string>>
     */
    public function availableWorkflows(): array
    {
        $grouped = [];

        foreach ($this->catalog->getWorkflowsWithTransitions() as $wfData) {
            $choices = [];
            foreach ($wfData['transitions'] as $transition) {
                $label = sprintf('%s (%s)', $transition['label'], $transition['name']);
                $choices[$label] = $transition['key'];
            }

            if ($choices !== []) {
                $grouped[$wfData['label']] = $choices;
            }
        }

        return $grouped;
    }
}
