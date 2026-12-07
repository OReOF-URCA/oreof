<?php

namespace App\Workflow;

use App\Classes\Mailer;
use App\DTO\WorkFlowData;
use App\Entity\User;
use App\Entity\WorkflowRoleNotificationConfig;
use App\Enums\CentreGestionEnum;
use App\Repository\EtablissementRepository;
use App\Repository\NotificationListeRepository;
use App\Repository\UserProfilRepository;
use App\Repository\WorkflowRoleNotificationConfigRepository;

class RecipientResolver
{
    public function __construct(
        private readonly UserProfilRepository                      $userProfilRepository,
        private readonly NotificationListeRepository               $notificationListeRepository,
        private readonly ?WorkflowRoleNotificationConfigRepository $roleConfigRepository = null,
        private readonly ?EtablissementRepository                  $etablissementRepository = null,
    )
    {
    }

    /**
     * @return array{recipients: list<User>, directEmails: list<string>, copies: list<string>}
     */
    public function resolveRecipients(string $workflowName, string $transitionName, WorkFlowData $workFlowData): array
    {
        $normalizedWorkflow = WorkflowNotificationCatalog::normalizeWorkflowName($workflowName);
        $recipients = [];
        $directEmails = [];
        $copies = [];

        $workflowCandidates = [$normalizedWorkflow];
        if ($normalizedWorkflow === 'changeRf') {
            $workflowCandidates[] = 'rf';
        }

        // 1) Destinataires issus des profils configurés sur l'étape/transition (NotificationListe)
        $profilConfigs = [];
        foreach ($workflowCandidates as $wfKey) {
            $profilConfigs = $this->notificationListeRepository->findBy([
                'workflow' => $wfKey,
                'step' => $transitionName,
            ]);
            if ($profilConfigs !== []) {
                break;
            }
        }

        foreach ($profilConfigs as $notifConfig) {
            $profil = $notifConfig->getProfil();
            if ($profil === null) {
                continue;
            }

            $userProfils = match ($profil->getCentre()) {
                CentreGestionEnum::CENTRE_GESTION_COMPOSANTE => $workFlowData->composante !== null
                    ? $this->userProfilRepository->findBy(['composante' => $workFlowData->composante, 'profil' => $profil])
                    : [],
                CentreGestionEnum::CENTRE_GESTION_FORMATION => $workFlowData->formation !== null
                    ? $this->userProfilRepository->findBy(['formation' => $workFlowData->formation, 'profil' => $profil])
                    : [],
                CentreGestionEnum::CENTRE_GESTION_PARCOURS => $workFlowData->parcours !== null
                    ? $this->userProfilRepository->findBy(['parcours' => $workFlowData->parcours, 'profil' => $profil])
                    : [],
                CentreGestionEnum::CENTRE_GESTION_ETABLISSEMENT => $this->resolveEtablissementUserProfils($workFlowData, $profil),
                default => $this->userProfilRepository->findBy(['profil' => $profil]),
            };

            foreach ($userProfils as $userProfil) {
                $user = $userProfil->getUser();
                if ($user instanceof User) {
                    $recipients[] = $user;
                }
            }
        }

        // 2) Destinataires complémentaires & copies (WorkflowRoleNotificationConfig)
        $roleConfig = $this->roleConfigRepository?->getRolesFor($normalizedWorkflow, $transitionName);
        if ($roleConfig instanceof WorkflowRoleNotificationConfig) {
            foreach ($roleConfig->getDestinataires() as $target) {
                if (!is_string($target) || trim($target) === '') {
                    continue;
                }
                $this->resolveTargetToken(trim($target), $workFlowData, $recipients, $directEmails);
            }

            foreach ($roleConfig->getCopies() as $copyTarget) {
                if (!is_string($copyTarget) || trim($copyTarget) === '') {
                    continue;
                }
                $this->resolveCopyToken(trim($copyTarget), $workFlowData, $copies);
            }
        }

        return [
            'recipients' => $this->deduplicateUsers($recipients),
            'directEmails' => $this->deduplicateEmails($directEmails),
            'copies' => $this->deduplicateEmails($copies),
        ];
    }

    /**
     * @return list<object>
     */
    private function resolveEtablissementUserProfils(WorkFlowData $workFlowData, mixed $profil): array
    {
        $etablissement = $workFlowData->getEtablissement() ?? $this->etablissementRepository?->findOneBy([]);
        if ($etablissement === null) {
            return $this->userProfilRepository->findBy(['etablissement' => 1, 'profil' => $profil]);
        }

        return $this->userProfilRepository->findBy(['etablissement' => $etablissement, 'profil' => $profil]);
    }

    /**
     * @param list<User> $recipients
     * @param list<string> $directEmails
     */
    private function resolveTargetToken(
        string       $token,
        WorkFlowData $workFlowData,
        array        &$recipients,
        array        &$directEmails,
    ): void
    {
        switch ($token) {
            case WorkflowNotificationCatalog::RECIPIENT_EMAIL_OREOF:
                $email = $this->resolveOreofEmail($workFlowData);
                if ($email !== null) {
                    $directEmails[] = $email;
                }
                break;
            case WorkflowNotificationCatalog::RECIPIENT_EMAIL_CENTRAL:
                $email = $this->resolveCentralEmail($workFlowData);
                if ($email !== null) {
                    $directEmails[] = $email;
                }
                break;
            case WorkflowNotificationCatalog::RECIPIENT_CHANGE_RF_ANCIEN:
                $user = $workFlowData->changeRf?->getAncienResponsable();
                if ($user instanceof User) {
                    $recipients[] = $user;
                }
                break;
            case WorkflowNotificationCatalog::RECIPIENT_CHANGE_RF_NOUVEAU:
                $user = $workFlowData->changeRf?->getNouveauResponsable();
                if ($user instanceof User) {
                    $recipients[] = $user;
                }
                break;
            default:
                if (filter_var($token, FILTER_VALIDATE_EMAIL) !== false) {
                    $directEmails[] = $token;
                }
                break;
        }
    }

    /**
     * @param list<string> $copies
     */
    private function resolveCopyToken(string $token, WorkFlowData $workFlowData, array &$copies): void
    {
        switch ($token) {
            case WorkflowNotificationCatalog::RECIPIENT_EMAIL_OREOF:
                $email = $this->resolveOreofEmail($workFlowData);
                if ($email !== null) {
                    $copies[] = $email;
                }
                break;
            case WorkflowNotificationCatalog::RECIPIENT_EMAIL_CENTRAL:
                $email = $this->resolveCentralEmail($workFlowData);
                if ($email !== null) {
                    $copies[] = $email;
                }
                break;
            default:
                if (filter_var($token, FILTER_VALIDATE_EMAIL) !== false) {
                    $copies[] = $token;
                }
                break;
        }
    }

    private function resolveOreofEmail(WorkFlowData $workFlowData): ?string
    {
        $email = $workFlowData->getEmailOreof()
            ?? $this->etablissementRepository?->findOneBy([])?->getEmailOreof()
            ?? Mailer::MAIL_GENERIC;

        return trim($email) !== '' ? trim($email) : null;
    }

    private function resolveCentralEmail(WorkFlowData $workFlowData): ?string
    {
        $email = $workFlowData->getEmailCentral()
            ?? $this->etablissementRepository?->findOneBy([])?->getEmailCentral();

        return is_string($email) && trim($email) !== '' ? trim($email) : null;
    }

    /**
     * @param list<User> $users
     * @return list<User>
     */
    private function deduplicateUsers(array $users): array
    {
        $unique = [];
        foreach ($users as $user) {
            $id = $user->getId();
            $key = $id !== null ? 'id:' . $id : 'obj:' . spl_object_id($user);
            $unique[$key] = $user;
        }

        return array_values($unique);
    }

    /**
     * @param list<string> $emails
     * @return list<string>
     */
    private function deduplicateEmails(array $emails): array
    {
        $unique = [];
        foreach ($emails as $email) {
            $trimmed = trim($email);
            if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }
            $unique[strtolower($trimmed)] ??= $trimmed;
        }

        return array_values($unique);
    }
}
