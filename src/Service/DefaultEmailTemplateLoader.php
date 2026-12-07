<?php

declare(strict_types=1);

namespace App\Service;

use App\Workflow\WorkflowNotificationCatalog;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Extrait un modèle de départ éditable en sandbox à partir des templates Twig par défaut.
 */
final class DefaultEmailTemplateLoader
{
    private string $projectDir;

    public function __construct(
        KernelInterface                              $kernel,
        private readonly WorkflowNotificationCatalog $catalog,
    )
    {
        $this->projectDir = $kernel->getProjectDir();
    }

    /**
     * @return array{subject: string, subjectParcours: string, subjectParcoursDefaut: string, bodyHtml: string, source: string}
     */
    public function loadForKey(string $workflowKey): array
    {
        $normalized = trim($workflowKey);
        if (str_starts_with($normalized, 'rf_')) {
            $normalized = 'changeRf_' . substr($normalized, 3);
        }

        [$wfName, $transitionName] = str_contains($normalized, '_')
            ? explode('_', $normalized, 2)
            : [$normalized, 'default'];

        $wfName = WorkflowNotificationCatalog::normalizeWorkflowName($wfName);
        $transitionLabel = $transitionName;

        $workflows = $this->catalog->getWorkflowsWithTransitions();
        if (isset($workflows[$wfName]['transitions'][$transitionName]['label'])) {
            $transitionLabel = (string)$workflows[$wfName]['transitions'][$transitionName]['label'];
        }

        $sourcePath = $this->resolveTemplateFile($wfName, $transitionName);
        $rawContent = is_file($sourcePath) ? (string)file_get_contents($sourcePath) : '';
        $bodyHtml = $this->extractEditableBody($rawContent, $transitionLabel);

        if ($bodyHtml === '') {
            $bodyHtml = "<p>Bonjour {{ user.fullName }},</p>\n<p>L'étape « {$transitionLabel} » a été enregistrée pour la formation <strong>{{ formation.displayLong }}</strong>.</p>";
        }

        return [
            'subject' => sprintf('[ORéOF] %s — {{ formation.display }}', $transitionLabel),
            'subjectParcours' => sprintf('[ORéOF] %s — {{ parcours.libelle }} ({{ formation.display }})', $transitionLabel),
            'subjectParcoursDefaut' => sprintf('[ORéOF] %s — {{ formation.display }}', $transitionLabel),
            'bodyHtml' => $bodyHtml,
            'source' => str_replace($this->projectDir . '/templates/', '', $sourcePath),
        ];
    }

    private function resolveTemplateFile(string $wf, string $transition): string
    {
        $workflowRoot = sprintf('%s/templates/mails/workflow', $this->projectDir);
        $candidates = array_values(array_unique([$wf, strtolower($wf)]));
        $existingDirs = is_dir($workflowRoot) ? (scandir($workflowRoot) ?: []) : [];

        foreach ($candidates as $dir) {
            if (!in_array($dir, $existingDirs, true)) {
                continue;
            }
            $candidate = sprintf('%s/templates/mails/workflow/%s/%s.html.twig', $this->projectDir, $dir, $transition);
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return sprintf('%s/templates/mails/workflow/default.html.twig', $this->projectDir);
    }

    private function extractEditableBody(string $twigSource, string $transitionLabel = ''): string
    {
        if ($twigSource === '') {
            return '';
        }

        if (preg_match('/\{%\s*block\s+content\s*%\}(.*?)\{%\s*endblock\s*%\}/s', $twigSource, $matches) === 1) {
            $content = $matches[1];
        } else {
            $content = preg_replace('/\{%\s*extends\s+[^%]+%\}/', '', $twigSource) ?? $twigSource;
        }

        // Supprimer les commentaires Twig, lignes {% set ... %} et le bloc interne historique non disponible en sandbox
        $content = preg_replace('/\{#.*?#\}/s', '', $content) ?? $content;
        $content = preg_replace('/\{%\s*set\s+[^%]+%\}/', '', $content) ?? $content;
        $content = preg_replace('/\{%\s*if\s+historique\b.*?Erreur d\'historique\.\.\.\s*\{%\s*endif\s*%\}/s', '', $content) ?? $content;
        $content = preg_replace('/\{%\s*if\s+historique\b.*?\{%\s*endif\s*%\}/s', '', $content) ?? $content;

        // Remplacer tous les appels à url(...) par context.url
        $content = preg_replace('/url\([^)]*\)/', 'context.url', $content) ?? $content;

        // Adapter les expressions Twig legacy en une passe unique (strtr évite les re-remplacements)
        $replacements = [
            '{{ eventKey|default(\'\') }}' => $transitionLabel !== '' ? $transitionLabel : '{{ context.url }}',
            '{{ eventKey }}' => $transitionLabel !== '' ? $transitionLabel : '',
            'texteFormation|raw' => 'formation.displayLong',
            'texteFormation' => 'formation.displayLong',
            'user.display' => 'user.fullName',
            'user is defined and user != null' => 'user.fullName',
            'parcours.formation.displayLong' => 'formation.displayLong',
            'formation.composantePorteuse.libelle' => 'context.composante',
            'composante.libelle' => 'context.composante',
            'formation is defined and formation != null and formation.slug != null' => 'formation.display and context.url',
            'formation is defined and formation != null' => 'formation.display',
            'parcours is defined and parcours != null and parcours.id != null' => 'parcours.libelle and context.url',
            'parcours is defined and parcours != null' => 'parcours.libelle',
            'fiche is defined and fiche != null and fiche.id != null' => 'context.fiche and context.url',
            'fiche is defined and fiche != null' => 'context.fiche',
            'fiche.libelle' => 'context.fiche',
            'parcours.isParcoursDefaut == true' => 'not formation.hasParcours',
            'parcours.isParcoursDefaut' => 'not formation.hasParcours',
            'hasParcours is defined and hasParcours' => 'formation.hasParcours',
            'hasParcours == true' => 'formation.hasParcours',
            'hasParcours' => 'formation.hasParcours',
            'payload is defined and payload.url is defined and payload.url' => 'context.url',
            'payload.url is defined and payload.url' => 'context.url',
            'payload.url' => 'context.url',
            'motif is defined and motif' => 'context.motif',
            'context.motif is defined' => 'context.motif',
            'context.motif' => 'context.motif',
            'motif|nl2br|raw' => 'context.motif|nl2br',
            'motif|nl2br' => 'context.motif|nl2br',
            'motif|raw' => 'context.motif',
            'motif' => 'context.motif',
            'date is defined and date' => 'context.date',
            'date is not null ? date|date(\'d/m/Y\') : \'-erreur date-\'' => 'context.date',
            'dateCfvu|date(\'d/m/Y\')' => 'context.date',
            'context.date|date(\'d/m/Y\')' => 'context.date',
            'date|date(\'d/m/Y\')' => 'context.date',
            'demande is defined and demande != null' => 'changeRf.type',
            'demande.typeRf != null and demande.typeRf.value' => 'changeRf.type',
            'demande.typeRf.value|default(\'\')' => 'changeRf.type',
            'demande.typeRf.value' => 'changeRf.type',
            'demande.ancienResponsable != null ? demande.ancienResponsable.display : \'Pas de responsable\'' => 'changeRf.ancienResponsable',
            'demande.nouveauResponsable != null ? demande.nouveauResponsable.display : \'Pas de responsable\'' => 'changeRf.nouveauResponsable',
            '|raw' => '',
        ];

        $content = strtr($content, $replacements);
        // Nettoyer d'éventuels blocs {% if ... %}{% else %}{% endif %} devenus vides après suppression de {% set ... %}
        $content = preg_replace('/\{%\s*if\s+not\s+formation\.hasParcours\s*%\}\s*\{%\s*else\s*%\}\s*\{%\s*endif\s*%\}/s', '', $content) ?? $content;
        $content = preg_replace('/\n{3,}/', "\n\n", $content) ?? $content;

        return trim($content);
    }
}
