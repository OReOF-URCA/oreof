<?php
/*
 * Copyright (c) 2025. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Controller/ConfigEmailController.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 11/10/2025 09:05
 */

namespace App\Controller;

use App\Classes\Mailer;
use App\Entity\EmailTemplate;
use App\Entity\User;
use App\Form\EmailTemplateType;
use App\Navigation\Breadcrumb\Attribute\Breadcrumb;
use App\Repository\EmailTemplateRepository;
use App\Service\DefaultEmailTemplateLoader;
use App\Service\EmailTemplateRenderer;
use App\Service\VariableRegistry;
use App\Workflow\WorkflowNotificationCatalog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/administration/config/email')]
#[IsGranted('ROLE_ADMIN')]
class ConfigEmailController extends BaseController
{
    public function __construct(
        private VariableRegistry           $varRegistry,
        private GetAvailableWorkflows      $getAvailableWorkflows,
        private EmailTemplateRenderer      $emailTemplateRenderer,
        private DefaultEmailTemplateLoader $defaultTemplateLoader,
    )
    {
    }

    #[Route('/', name: 'app_config_email')]
    public function index(EmailTemplateRepository $repo): Response
    {
        $templates = $repo->findBy([], ['workflow' => 'ASC']);

        return $this->render('config_email/index.html.twig', [
            'templates' => $templates,
        ]);
    }

    #[Route('/new', name: 'admin_email_template_new', methods: ['GET', 'POST'])]
    #[Breadcrumb(menuKey: 'administration.config_emails')]
    #[Breadcrumb(label: 'Création')]
    public function new(
        Request                 $request,
        EntityManagerInterface  $em,
        EmailTemplateRepository $repo,
    ): Response
    {
        $requestedWorkflow = trim($request->query->getString('workflow'));
        if ($requestedWorkflow !== '') {
            if (str_starts_with($requestedWorkflow, 'rf_')) {
                $requestedWorkflow = 'changeRf_' . substr($requestedWorkflow, 3);
            }

            $existing = $repo->findOneBy(['workflow' => $requestedWorkflow]);
            if ($existing instanceof EmailTemplate) {
                return $this->redirectToRoute('admin_email_template_edit', ['id' => $existing->getId()]);
            }
        }

        $tpl = new EmailTemplate();
        $tpl->setAvailableVariables($this->varRegistry->describeAll());

        $groupedWorkflows = $this->getAvailableWorkflows->availableWorkflows();
        if ($requestedWorkflow !== '' && $this->isWorkflowChoiceValid($requestedWorkflow, $groupedWorkflows)) {
            $tpl->setWorkflow($requestedWorkflow);
            $starter = $this->defaultTemplateLoader->loadForKey($requestedWorkflow);
            $tpl->setSubject($starter['subject']);
            $tpl->setBodyHtml($starter['bodyHtml']);
        }

        $form = $this->createForm(EmailTemplateType::class, $tpl, [
            'template_workflows' => $groupedWorkflows,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->normalizeLegacyWorkflowKey($tpl);
            $this->attachTwigValidationErrors($form, $tpl);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($tpl);
            $em->flush();
            foreach ($this->emailTemplateRenderer->findUnknownVariables($tpl) as $warning) {
                $this->addFlash('warning', $warning);
            }
            $this->addFlash('success', 'Template créé.');
            return $this->redirectToRoute('app_config_email');
        }

        return $this->render('config_email/new.html.twig', [
            'form' => $form,
            'template' => $tpl,
            'variables' => $tpl->getAvailableVariables(),
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_email_template_edit', methods: ['GET', 'POST'])]
    #[Breadcrumb(menuKey: 'administration.config_emails')]
    #[Breadcrumb(label: 'Modification')]
    public function edit(EmailTemplate $tpl, Request $request, EntityManagerInterface $em): Response
    {
        // Toujours remettre à jour la liste de variables exposées (utile si de nouveaux providers)
        $tpl->setAvailableVariables($this->varRegistry->describeAll());
        $this->normalizeLegacyWorkflowKey($tpl);

        $form = $this->createForm(EmailTemplateType::class, $tpl, [
            'template_workflows' => $this->getAvailableWorkflows->availableWorkflows(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->normalizeLegacyWorkflowKey($tpl);
            $this->attachTwigValidationErrors($form, $tpl);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            foreach ($this->emailTemplateRenderer->findUnknownVariables($tpl) as $warning) {
                $this->addFlash('warning', $warning);
            }
            $this->addFlash('success', 'Template mis à jour.');
            return $this->redirectToRoute('app_config_email');
        }

        return $this->render('config_email/edit.html.twig', [
            'form' => $form,
            'template' => $tpl,
            'variables' => $tpl->getAvailableVariables(),
        ]);
    }

    #[Route('/{id}/toggle', name: 'admin_email_template_toggle', methods: ['POST'])]
    public function toggle(EmailTemplate $tpl, Request $request, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('toggle_email_template_' . $tpl->getId(), $request->request->getString('_token'))) {
            $tpl->setIsActive(!$tpl->isActive());
            $em->flush();
            $this->addFlash('success', $tpl->isActive() ? 'Template activé.' : 'Template passé en brouillon (le modèle par défaut est utilisé).');
        }

        return $this->redirectToRoute('app_config_email');
    }

    #[Route('/{id}', name: 'admin_email_template_delete', methods: ['POST', 'DELETE'], requirements: ['id' => '\d+'])]
    public function delete(EmailTemplate $tpl, Request $request, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('delete_email_template_' . $tpl->getId(), $request->request->getString('_token'))) {
            $em->remove($tpl);
            $em->flush();
            $this->addFlash('success', 'Template supprimé.');
        }
        return $this->redirectToRoute('app_config_email');
    }

    #[Route('/default-template', name: 'admin_email_template_default', methods: ['GET'])]
    public function defaultTemplate(Request $request): JsonResponse
    {
        $workflow = trim($request->query->getString('workflow'));
        if ($workflow === '') {
            return new JsonResponse(['error' => 'Veuillez sélectionner une clé fonctionnelle.'], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse($this->defaultTemplateLoader->loadForKey($workflow));
    }

    /**
     * Preview live: renvoie subject/html/text rendus en mode 'preview' + éventuels avertissements
     */
    #[Route('/preview/render', name: 'admin_email_template_preview', methods: ['POST'])]
    public function preview(
        Request $request,
        EmailTemplateRenderer $renderer
    ): JsonResponse
    {
        [$tpl, $overrides, $subjectVariant] = $this->buildTemplateFromRequest($request);

        try {
            $out = $renderer->render($tpl, context: [], mode: 'preview', previewOverrides: $overrides, subjectVariant: $subjectVariant);
            $out['warnings'] = $renderer->findUnknownVariables($tpl);

            return new JsonResponse($out);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/send-test', name: 'admin_email_template_send_test', methods: ['POST'])]
    public function sendTest(
        Request               $request,
        EmailTemplateRenderer $renderer,
        MailerInterface       $mailer,
    ): JsonResponse
    {
        $user = $this->getUser();
        $recipient = $user instanceof User ? trim((string)$user->getEmail()) : '';
        if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            return new JsonResponse(['error' => 'Votre compte ne possède pas d\'adresse email valide pour recevoir le test.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        [$tpl, $overrides, $subjectVariant] = $this->buildTemplateFromRequest($request);
        if ($user instanceof User && $user->getDisplay() !== '') {
            $overrides['user'] = array_merge($overrides['user'] ?? [], [
                'fullName' => $user->getDisplay(),
                'email' => $recipient,
            ]);
        }

        try {
            $out = $renderer->render($tpl, context: [], mode: 'preview', previewOverrides: $overrides, subjectVariant: $subjectVariant);

            $email = (new Email())
                ->from(Mailer::MAIL_GENERIC)
                ->replyTo(Mailer::MAIL_GENERIC)
                ->to($recipient)
                ->subject('[TEST] ' . (trim($out['subject']) !== '' ? $out['subject'] : 'Aperçu modèle ORéOF'))
                ->html($out['html']);

            if (trim($out['text']) !== '') {
                $email->text($out['text']);
            }

            $mailer->send($email);

            return new JsonResponse([
                'ok' => true,
                'recipient' => $recipient,
            ]);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * @return array{0: EmailTemplate, 1: array<string, array<string, mixed>>, 2: ?string}
     */
    private function buildTemplateFromRequest(Request $request): array
    {
        $subject = (string)$request->request->get('subject', '');
        $subjectVariant = $request->request->get('subjectVariant');
        $subjectVariant = is_string($subjectVariant) && $subjectVariant !== '' ? $subjectVariant : null;
        $bodyHtml = (string)$request->request->get('bodyHtml', '');
        $bodyText = $request->request->get('bodyText');
        $bodyText = is_string($bodyText) && $bodyText !== '' ? $bodyText : null;
        $inAppTitle = $request->request->get('inAppTitle');
        $inAppBody = $request->request->get('inAppBody');
        $useBaseLayout = $request->request->get('useBaseLayout', '1');

        $tpl = (new EmailTemplate())
            ->setSubject($subject)
            ->setBodyHtml($bodyHtml)
            ->setBodyText($bodyText)
            ->setInAppTitle(is_string($inAppTitle) && $inAppTitle !== '' ? $inAppTitle : null)
            ->setInAppBody(is_string($inAppBody) && $inAppBody !== '' ? $inAppBody : null)
            ->setUseBaseLayout($useBaseLayout !== '0' && $useBaseLayout !== 'false')
            ->setWorkflow((string)$request->request->get('workflow', 'preview.workflow'));

        $subjectsMap = [];
        if ($jsonSubjects = $request->request->get('subjects')) {
            $decoded = json_decode((string)$jsonSubjects, true) ?: [];
            if (is_array($decoded)) {
                $subjectsMap = array_filter($decoded, static fn($v): bool => is_string($v) && trim($v) !== '');
            }
        }
        foreach (['parcours' => 'subjectParcours', 'parcours_par_defaut' => 'subjectParcoursDefaut'] as $variantKey => $paramName) {
            $val = $request->request->get($paramName);
            if (is_string($val) && trim($val) !== '') {
                $subjectsMap[$variantKey] = trim($val);
            }
        }
        $tpl->setSubjects($subjectsMap);

        $overrides = [];
        if ($json = $request->request->get('overrides')) {
            $decodedOverrides = json_decode((string)$json, true) ?: [];
            if (is_array($decodedOverrides)) {
                $overrides = $decodedOverrides;
            }
        }

        $hasParcoursParam = $request->request->get('hasParcours');
        if ($hasParcoursParam !== null && $hasParcoursParam !== '') {
            $hasParcours = $hasParcoursParam === '1' || $hasParcoursParam === 'true';
            $overrides['formation'] = array_merge(
                is_array($overrides['formation'] ?? null) ? $overrides['formation'] : [],
                ['hasParcours' => $hasParcours]
            );
            if ($subjectVariant === null || $subjectVariant === 'auto') {
                $subjectVariant = $hasParcours ? 'parcours' : 'parcours_par_defaut';
            }
        } elseif ($subjectVariant === 'auto') {
            $subjectVariant = null;
        }

        return [$tpl, $overrides, $subjectVariant];
    }

    private function normalizeLegacyWorkflowKey(EmailTemplate $tpl): void
    {
        $wfKey = (string)$tpl->getWorkflow();
        if (str_starts_with($wfKey, 'rf_')) {
            $tpl->setWorkflow(WorkflowNotificationCatalog::normalizeWorkflowName('rf') . '_' . substr($wfKey, 3));
        }
    }

    private function attachTwigValidationErrors(FormInterface $form, EmailTemplate $tpl): void
    {
        foreach ($this->emailTemplateRenderer->validate($tpl) as $field => $errorMessage) {
            $error = new FormError('Template Twig invalide : ' . $errorMessage);
            if ($form->has($field)) {
                $form->get($field)->addError($error);
            } else {
                $form->addError($error);
            }
        }
    }

    /**
     * @param array<string, array<string, string>> $groupedChoices
     */
    private function isWorkflowChoiceValid(string $workflowKey, array $groupedChoices): bool
    {
        foreach ($groupedChoices as $choices) {
            if (in_array($workflowKey, $choices, true)) {
                return true;
            }
        }

        return false;
    }
}
