<?php
/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/src/Controller/Config/NoticationListeController.php
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 11/03/2023 12:18
 */

namespace App\Controller\Config;

use App\Entity\NotificationListe;
use App\Entity\WorkflowRoleNotificationConfig;
use App\Repository\EmailTemplateRepository;
use App\Repository\NotificationListeRepository;
use App\Repository\ProfilRepository;
use App\Repository\WorkflowRoleNotificationConfigRepository;
use App\Utils\JsonRequest;
use App\Workflow\WorkflowNotificationCatalog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class NoticationListeController extends AbstractController
{
    #[Route('/administration/notification/liste', name: 'app_notication_liste')]
    public function index(
        ProfilRepository                         $profilRepository,
        WorkflowNotificationCatalog              $catalog,
        NotificationListeRepository              $notificationListeRepository,
        WorkflowRoleNotificationConfigRepository $roleConfigRepository,
        EmailTemplateRepository                  $emailTemplateRepository,
    ): Response {
        $notifications = $notificationListeRepository->findAll();
        $tNotifs = [];

        foreach ($notifications as $notif) {
            $profilId = $notif->getProfil()?->getId();
            $wfRaw = $notif->getWorkflow();
            $step = $notif->getStep();
            if ($profilId === null || $wfRaw === null || $wfRaw === '' || $step === null || $step === '') {
                continue;
            }

            $wf = WorkflowNotificationCatalog::normalizeWorkflowName($wfRaw);
            $cle = $wf . '_' . $step;
            if (!array_key_exists($cle, $tNotifs)) {
                $tNotifs[$cle] = [];
            }
            if (!in_array($profilId, $tNotifs[$cle], true)) {
                $tNotifs[$cle][] = $profilId;
            }
        }

        $roleConfigs = $roleConfigRepository->findAllIndexedByKey();
        $emailTemplates = $emailTemplateRepository->findAllIndexedByWorkflow();
        $workflows = $catalog->getWorkflowsWithTransitions();

        $complements = [];
        $specialRecipientsByWorkflow = [];
        $allSpecialTokens = array_keys(WorkflowNotificationCatalog::getSpecialRecipientOptions());
        $specialCopyTokens = array_keys(WorkflowNotificationCatalog::getSpecialCopyOptions());

        foreach ($workflows as $wfName => $wfData) {
            $specialRecipientsByWorkflow[$wfName] = WorkflowNotificationCatalog::getSpecialRecipientOptions($wfName);

            foreach ($wfData['transitions'] as $tName => $tData) {
                $key = $tData['key'];
                $cfg = $roleConfigs[$key] ?? ($wfName === 'changeRf' ? ($roleConfigs['rf_' . $tName] ?? null) : null);

                $destinataires = $cfg?->getDestinataires() ?? [];
                $copies = $cfg?->getCopies() ?? [];

                $selectedSpecialDest = [];
                $customDestEmails = [];
                foreach ($destinataires as $entry) {
                    if (!is_string($entry) || trim($entry) === '') {
                        continue;
                    }
                    $trimmed = trim($entry);
                    if (in_array($trimmed, $allSpecialTokens, true)) {
                        $selectedSpecialDest[] = $trimmed;
                    } else {
                        $customDestEmails[] = $trimmed;
                    }
                }

                $selectedSpecialCopies = [];
                $customCopyEmails = [];
                foreach ($copies as $entry) {
                    if (!is_string($entry) || trim($entry) === '') {
                        continue;
                    }
                    $trimmed = trim($entry);
                    if (in_array($trimmed, $specialCopyTokens, true)) {
                        $selectedSpecialCopies[] = $trimmed;
                    } else {
                        $customCopyEmails[] = $trimmed;
                    }
                }

                if (!isset($emailTemplates[$key]) && $wfName === 'changeRf' && isset($emailTemplates['rf_' . $tName])) {
                    $emailTemplates[$key] = $emailTemplates['rf_' . $tName];
                }

                $complements[$key] = [
                    'specialDestinataires' => array_values(array_unique($selectedSpecialDest)),
                    'customDestinataires' => implode(', ', $customDestEmails),
                    'specialCopies' => array_values(array_unique($selectedSpecialCopies)),
                    'customCopies' => implode(', ', $customCopyEmails),
                ];
            }
        }

        return $this->render('notication_liste/index.html.twig', [
            'notifications' => $tNotifs,
            'workflows' => $workflows,
            'profils' => $profilRepository->findBy([], ['isMailing' => 'DESC', 'libelle' => 'ASC']),
            'complements' => $complements,
            'specialRecipientsByWorkflow' => $specialRecipientsByWorkflow,
            'specialCopies' => WorkflowNotificationCatalog::getSpecialCopyOptions(),
            'emailTemplates' => $emailTemplates,
        ]);
    }

    #[Route('/administration/notication/liste/mise-a-jour', name: 'app_notification_liste_mise_a_jour', methods: ['POST'])]
    public function miseAJour(
        Request $request,
        EntityManagerInterface $entityManager,
        ProfilRepository            $profilRepository,
        NotificationListeRepository $notificationListeRepository,
    ): Response {
        try {
            $data = JsonRequest::getFromRequest($request);
        } catch (\JsonException) {
            return $this->json(false, Response::HTTP_BAD_REQUEST);
        }

        $idProfil = $data['idProfil'] ?? null;
        $workflowKey = $data['workflow'] ?? null;
        $value = (bool)($data['value'] ?? false);

        if (!is_scalar($idProfil) || !is_string($workflowKey) || !str_contains($workflowKey, '_')) {
            return $this->json(false, Response::HTTP_BAD_REQUEST);
        }

        $profil = $profilRepository->find($idProfil);
        if ($profil === null) {
            return $this->json(false, Response::HTTP_NOT_FOUND);
        }

        [$wfRaw, $step] = explode('_', $workflowKey, 2);
        $wfName = WorkflowNotificationCatalog::normalizeWorkflowName($wfRaw);
        if (!isset(WorkflowNotificationCatalog::WORKFLOWS[$wfName]) || trim($step) === '') {
            return $this->json(false, Response::HTTP_BAD_REQUEST);
        }

        $workflowCandidates = $wfName === 'changeRf' ? ['changeRf', 'rf'] : [$wfName];
        $existing = $notificationListeRepository->findBy([
            'profil' => $profil,
            'workflow' => $workflowCandidates,
            'step' => $step,
        ]);

        if ($value === false) {
            foreach ($existing as $notif) {
                $entityManager->remove($notif);
            }
            $entityManager->flush();

            return $this->json(true);
        }

        $keptOne = false;
        foreach ($existing as $notif) {
            if (!$keptOne) {
                if ($notif->getWorkflow() !== $wfName) {
                    $notif->setWorkflow($wfName);
                }
                $keptOne = true;
            } else {
                $entityManager->remove($notif);
            }
        }

        if (!$keptOne) {
            $notif = new NotificationListe();
            $notif->setProfil($profil);
            $notif->setWorkflow($wfName);
            $notif->setStep($step);
            $entityManager->persist($notif);
        }

        $entityManager->flush();

        return $this->json(true);
    }

    #[Route('/administration/notification/liste/complement', name: 'app_notification_liste_complement_mise_a_jour', methods: ['POST'])]
    public function miseAJourComplement(
        Request                                  $request,
        EntityManagerInterface                   $entityManager,
        WorkflowNotificationCatalog              $catalog,
        WorkflowRoleNotificationConfigRepository $roleConfigRepository,
    ): JsonResponse
    {
        try {
            $data = JsonRequest::getFromRequest($request);
        } catch (\JsonException) {
            return $this->json(['ok' => false, 'error' => 'Requête JSON invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $wfRaw = is_string($data['workflow'] ?? null) ? $data['workflow'] : '';
        $wfName = WorkflowNotificationCatalog::normalizeWorkflowName($wfRaw);
        $step = is_string($data['step'] ?? null) ? trim($data['step']) : '';

        if (!isset(WorkflowNotificationCatalog::WORKFLOWS[$wfName]) || $step === '' || $catalog->resolveTransitionLabelByName($wfName, $step) === null) {
            return $this->json(['ok' => false, 'error' => 'Workflow ou transition invalide.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $allowedDestTokens = array_keys(WorkflowNotificationCatalog::getSpecialRecipientOptions($wfName));
        $allowedCopyTokens = array_keys(WorkflowNotificationCatalog::getSpecialCopyOptions());

        $rawSpecialDest = is_array($data['destinataires'] ?? null) ? $data['destinataires'] : [];
        $rawSpecialCopies = is_array($data['copies'] ?? null) ? $data['copies'] : [];

        $specialDest = [];
        foreach ($rawSpecialDest as $token) {
            if (is_string($token) && in_array($token, $allowedDestTokens, true) && !in_array($token, $specialDest, true)) {
                $specialDest[] = $token;
            }
        }

        $specialCopies = [];
        foreach ($rawSpecialCopies as $token) {
            if (is_string($token) && in_array($token, $allowedCopyTokens, true) && !in_array($token, $specialCopies, true)) {
                $specialCopies[] = $token;
            }
        }

        try {
            $customDest = $this->parseAndValidateEmails(is_string($data['customDestinataires'] ?? null) ? $data['customDestinataires'] : '');
            $customCopies = $this->parseAndValidateEmails(is_string($data['customCopies'] ?? null) ? $data['customCopies'] : '');
        } catch (\InvalidArgumentException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $finalDestinataires = array_values(array_merge($specialDest, $customDest));
        $finalCopies = array_values(array_merge($specialCopies, $customCopies));

        $config = $roleConfigRepository->findOneBy([
            'workflowName' => $wfName,
            'placeName' => $step,
        ]);

        if ($finalDestinataires === [] && $finalCopies === []) {
            if ($config !== null) {
                $entityManager->remove($config);
                $entityManager->flush();
            }

            return $this->json([
                'ok' => true,
                'destinataires' => [],
                'copies' => [],
            ]);
        }

        if (!$config instanceof WorkflowRoleNotificationConfig) {
            $config = new WorkflowRoleNotificationConfig();
            $config->setWorkflowName($wfName);
            $config->setPlaceName($step);
            $entityManager->persist($config);
        }

        $config->setDestinataires($finalDestinataires);
        $config->setCopies($finalCopies);
        $entityManager->flush();

        return $this->json([
            'ok' => true,
            'destinataires' => $finalDestinataires,
            'copies' => $finalCopies,
        ]);
    }

    /**
     * @return list<string>
     */
    private function parseAndValidateEmails(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        $parts = preg_split('/[\s,;]+/', $raw) ?: [];
        $valid = [];
        foreach ($parts as $part) {
            $email = trim($part);
            if ($email === '') {
                continue;
            }
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new \InvalidArgumentException(sprintf('Adresse email invalide : %s', $email));
            }
            $valid[strtolower($email)] = $email;
        }

        return array_values($valid);
    }
}
