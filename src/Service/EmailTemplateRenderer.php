<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\EmailTemplate;
use Twig\Environment;
use Twig\Extension\SandboxExtension;

/**
 * Rend les templates d'e-mail avec Twig en sandbox.
 * - Supporte HTML + Text + Subject
 * - S'appuie sur VariableRegistry pour construire le contexte sûr
 */
final class EmailTemplateRenderer
{
    public function __construct(
        private readonly Environment      $twig,
        private readonly VariableRegistry $variables
    )
    {
    }

    /**
     * @param array<string,mixed> $context Contexte brut (runtime ou partiel en preview)
     * @param 'runtime'|'preview' $mode Mode de rendu
     * @param array<string,array<string,mixed>> $previewOverrides Overrides par namespace pour la preview
     * @return array{subject:string, html:string, text:string}
     */
    public function render(
        EmailTemplate $tpl,
        array         $context = [],
        string        $mode = 'runtime',
        array   $previewOverrides = [],
        ?string $subjectVariant = null
    ): array
    {
        // Résout un contexte "safe" et aplati (namespaces au 1er niveau)
        $safeVars = $this->variables->resolveForKey($tpl->getWorkflow() ?? '', $context, $mode, $previewOverrides);

        // Assure la sandbox pendant tout le rendu (même si non activée globalement)
        /** @var SandboxExtension $sandbox */
        $sandbox = $this->twig->getExtension(SandboxExtension::class);
        $sandbox->enableSandbox();

        try {
            $subjectTpl = $tpl->getSubject(); // défaut
            if ($subjectVariant) {
                $map = $tpl->getSubjects();
                if (isset($map[$subjectVariant]) && is_string($map[$subjectVariant]) && $map[$subjectVariant] !== '') {
                    $subjectTpl = $map[$subjectVariant];
                }
            }
            $subject = $this->twig->createTemplate($subjectTpl ?? '')->render($safeVars);

            $html = $this->twig->createTemplate($tpl->getBodyHtml() ?? '')->render($safeVars);

            $textTpl = $tpl->getBodyText();
            $text = $textTpl !== null && $textTpl !== ''
                ? $this->twig->createTemplate($textTpl)->render($safeVars)
                : trim(strip_tags($html));
        } finally {
            $sandbox->disableSandbox();
        }

        if ($tpl->isUseBaseLayout()) {
            $signatureHtml = '';
            try {
                $signatureHtml = $this->twig->render('mails/_signature_oreof.html.twig');
            } catch (\Throwable) {
                $signatureHtml = "<p>Cordialement,<br>Le Service des Enseignements et de la Scolarité</p><p>Ce mail est envoyé automatiquement par la plateforme ORéOF</p>";
            }

            $html = sprintf(
                '<div style="font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; color: #1f2937; line-height: 1.55;">%s<hr style="margin: 20px 0; border: 0; border-top: 1px solid #e5e7eb;">%s</div>',
                $html,
                $signatureHtml
            );

            $signatureText = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $signatureHtml)));
            if ($signatureText !== '') {
                $text = trim($text . "\n\n--\n" . $signatureText);
            }
        }

        return [
            'subject' => $subject,
            'html' => $html,
            'text' => $text,
        ];
    }

    /**
     * Rend les champs optionnels de notification in-app en sandbox.
     *
     * @param array<string,mixed> $context
     * @param 'runtime'|'preview' $mode
     * @return array{title: ?string, body: ?string}
     */
    public function renderInApp(EmailTemplate $tpl, array $context = [], string $mode = 'runtime'): array
    {
        $rawTitle = $tpl->getInAppTitle();
        $rawBody = $tpl->getInAppBody();
        $hasTitle = is_string($rawTitle) && trim($rawTitle) !== '';
        $hasBody = is_string($rawBody) && trim($rawBody) !== '';

        if (!$hasTitle && !$hasBody) {
            return ['title' => null, 'body' => null];
        }

        $safeVars = $this->variables->resolveForKey($tpl->getWorkflow() ?? '', $context, $mode, []);

        /** @var SandboxExtension $sandbox */
        $sandbox = $this->twig->getExtension(SandboxExtension::class);
        $sandbox->enableSandbox();

        try {
            $title = $hasTitle ? trim($this->twig->createTemplate($rawTitle)->render($safeVars)) : null;
            $body = $hasBody ? trim($this->twig->createTemplate($rawBody)->render($safeVars)) : null;

            return [
                'title' => $title !== '' ? $title : null,
                'body' => $body !== '' ? $body : null,
            ];
        } finally {
            $sandbox->disableSandbox();
        }
    }

    /**
     * Valide la syntaxe Twig et la sandbox de tous les champs d'un EmailTemplate.
     *
     * @return array<string, string> Map nom de champ => message d'erreur
     */
    public function validate(EmailTemplate $tpl): array
    {
        $safeVars = $this->variables->resolveForKey($tpl->getWorkflow() ?? '', [], 'preview', []);

        /** @var SandboxExtension $sandbox */
        $sandbox = $this->twig->getExtension(SandboxExtension::class);
        $sandbox->enableSandbox();
        $errors = [];

        try {
            $subject = $tpl->getSubject();
            if ($subject !== null && $subject !== '') {
                try {
                    $this->twig->createTemplate($subject)->render($safeVars);
                } catch (\Throwable $e) {
                    $errors['subject'] = $e->getMessage();
                }
            }

            foreach ($tpl->getSubjects() as $variant => $variantSubject) {
                if (!is_string($variantSubject) || $variantSubject === '') {
                    continue;
                }
                try {
                    $this->twig->createTemplate($variantSubject)->render($safeVars);
                } catch (\Throwable $e) {
                    $field = match ((string)$variant) {
                        'parcours' => 'subjectParcours',
                        'parcours_par_defaut' => 'subjectParcoursDefaut',
                        default => 'subjects',
                    };
                    $errors[$field] = sprintf('Variante "%s" : %s', (string)$variant, $e->getMessage());
                    break;
                }
            }

            $bodyHtml = $tpl->getBodyHtml();
            if ($bodyHtml !== null && $bodyHtml !== '') {
                try {
                    $this->twig->createTemplate($bodyHtml)->render($safeVars);
                } catch (\Throwable $e) {
                    $errors['bodyHtml'] = $e->getMessage();
                }
            }

            $bodyText = $tpl->getBodyText();
            if ($bodyText !== null && $bodyText !== '') {
                try {
                    $this->twig->createTemplate($bodyText)->render($safeVars);
                } catch (\Throwable $e) {
                    $errors['bodyText'] = $e->getMessage();
                }
            }

            $inAppTitle = $tpl->getInAppTitle();
            if ($inAppTitle !== null && $inAppTitle !== '') {
                try {
                    $this->twig->createTemplate($inAppTitle)->render($safeVars);
                } catch (\Throwable $e) {
                    $errors['inAppTitle'] = $e->getMessage();
                }
            }

            $inAppBody = $tpl->getInAppBody();
            if ($inAppBody !== null && $inAppBody !== '') {
                try {
                    $this->twig->createTemplate($inAppBody)->render($safeVars);
                } catch (\Throwable $e) {
                    $errors['inAppBody'] = $e->getMessage();
                }
            }
        } finally {
            $sandbox->disableSandbox();
        }

        return $errors;
    }

    /**
     * Détecte les références `namespace.cle` absentes du registre de variables (ex. faute de frappe),
     * afin d'alerter sans bloquer même lorsque Twig `strict_variables` est désactivé.
     *
     * @return list<string>
     */
    public function findUnknownVariables(EmailTemplate $tpl): array
    {
        $knownKeys = array_keys($this->variables->describeAll());
        $knownSet = array_flip($knownKeys);

        $fields = [
            'Sujet' => $tpl->getSubject(),
            'Corps HTML' => $tpl->getBodyHtml(),
            'Texte brut' => $tpl->getBodyText(),
            'Titre in-app' => $tpl->getInAppTitle(),
            'Texte in-app' => $tpl->getInAppBody(),
        ];

        foreach ($tpl->getSubjects() as $variant => $val) {
            if (is_string($val)) {
                $fields['Variante ' . $variant] = $val;
            }
        }

        $warnings = [];
        foreach ($fields as $label => $content) {
            if (!is_string($content) || trim($content) === '') {
                continue;
            }
            if (preg_match_all('/(?:\{\{|\{%)\s*.*?(?:\}\}|%\})/s', $content, $blocks) < 1) {
                continue;
            }
            foreach ($blocks[0] as $block) {
                // Retirer les littéraux entre guillemets pour éviter les faux positifs (ex: "formation.fr")
                $cleaned = preg_replace('/(["\'])(?:(?=(\\\\?))\2.)*?\1/', ' ', $block) ?? $block;
                if (preg_match_all('/\b([a-zA-Z_][a-zA-Z0-9_]*\.[a-zA-Z0-9_]+)\b/', $cleaned, $refs) < 1) {
                    continue;
                }
                foreach ($refs[1] as $varRef) {
                    if (!isset($knownSet[$varRef])) {
                        $warnings[$label . ':' . $varRef] = sprintf('Variable inconnue « %s » dans « %s ».', $varRef, $label);
                    }
                }
            }
        }

        return array_values($warnings);
    }
}
