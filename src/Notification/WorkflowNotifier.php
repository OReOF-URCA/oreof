<?php

namespace App\Notification;

use App\DTO\WorkFlowData;
use App\Entity\ChangeRf;
use App\Entity\DpeFormation;
use App\Entity\DpeParcours;
use App\Entity\EmailTemplate;
use App\Entity\FicheMatiere;
use App\Entity\Formation;
use App\Entity\Notification;
use App\Entity\Parcours;
use App\Entity\User;
use App\Message\WorkflowEmailNotification;
use App\Repository\EmailTemplateRepository;
use App\Service\EmailTemplateRenderer;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

class WorkflowNotifier
{
    private string $baseDir;

    public function __construct(
        KernelInterface $kernel,
        private readonly EntityManagerInterface   $em,
        private readonly NotificationPreferenceResolver $preferenceResolver,
        private readonly MessageBusInterface      $messageBus,
        private readonly Environment              $twig,
        private readonly ?UrlGeneratorInterface $urlGenerator = null,
        private readonly ?EmailTemplateRepository $emailTemplateRepository = null,
        private readonly ?EmailTemplateRenderer   $emailTemplateRenderer = null,
        private readonly ?LoggerInterface         $logger = null,
    )
    {
        $this->baseDir = $kernel->getProjectDir();
    }

    /**
     * @param array<int, User|mixed> $recipients
     * @param array<string, mixed> $context
     */
    public function notify(array $recipients, string $eventKey, string $wf, array $context): void
    {
        $emailDelay = 0;
        $transition = $this->extractTransition($eventKey);
        $fromPlace = is_string($context['fromPlace'] ?? null) && $context['fromPlace'] !== ''
            ? $context['fromPlace']
            : null;
        $copies = $this->sanitizeEmailList($context['copies'] ?? []);
        $directEmails = $this->sanitizeEmailList($context['directEmails'] ?? []);
        $copiesSent = false;

        $customTemplate = $this->emailTemplateRepository?->findOneForWorkflowAndTransition($wf, $transition);
        $dataArray = $this->extractDataArray($context['data'] ?? null);
        $sentUserEmails = [];

        foreach ($recipients as $user) {
            if (!$user instanceof User) {
                continue;
            }

            $pref = $this->preferenceResolver->resolveFor($user, $wf, $fromPlace, $transition);
            $payload = $this->buildPayload($wf, $transition, $eventKey, $context, $user);

            // EMAIL
            $userEmail = $user->getEmail();
            if ($pref->channelAllowed('email') && null !== $userEmail && '' !== trim($userEmail)) {
                $normalizedEmail = trim($userEmail);
                $sentUserEmails[strtolower($normalizedEmail)] = true;

                [$emailSubject, $html, $text] = $this->renderEmailContent(
                    $wf,
                    $transition,
                    $context,
                    $payload,
                    $dataArray,
                    $user,
                    $customTemplate,
                );

                $ccForMessage = (!$copiesSent && $copies !== []) ? $copies : [];
                $copiesSent = true;

                $this->messageBus->dispatch(
                    new WorkflowEmailNotification(
                        [$normalizedEmail],
                        $emailSubject,
                        $html,
                        $ccForMessage,
                        $text,
                    ),
                    [new DelayStamp($emailDelay)],
                );
                $emailDelay += 1500;
            }

            // IN-APP
            if ($pref->channelAllowed('inapp')) {
                $n = new Notification();
                $n->setDestinataire($user);

                $title = $context['payload']['title'] ?? ('notif.' . $wf . '.' . $transition);
                $body = $context['payload']['body'] ?? ($context['subject'] ?? ('notif.' . $wf . '.' . $transition));

                if ($customTemplate instanceof EmailTemplate && $this->emailTemplateRenderer !== null) {
                    try {
                        $inAppRendered = $this->emailTemplateRenderer->renderInApp(
                            $customTemplate,
                            array_merge(
                                $dataArray,
                                is_array($context['context'] ?? null) ? $context['context'] : [],
                                [
                                    'user' => $user,
                                    'url' => $this->resolveEmailUrl($payload),
                                ]
                            ),
                            'runtime',
                        );
                        if ($inAppRendered['title'] !== null) {
                            $title = $inAppRendered['title'];
                        }
                        if ($inAppRendered['body'] !== null) {
                            $body = $inAppRendered['body'];
                        }
                    } catch (\Throwable $e) {
                        $this->logger?->warning('Erreur lors du rendu de la notification in-app personnalisée.', [
                            'workflow' => $wf,
                            'transition' => $transition,
                            'exception' => $e->getMessage(),
                        ]);
                    }
                }

                $n->setTitle($title);
                $n->setBody($body);
                $n->setPayload($payload);
                $this->em->persist($n);
            }
        }

        // Envoi aux adresses directes configurées (ex. EMAIL_OREOF, EMAIL_CENTRAL, emails saisis en admin)
        $remainingDirectEmails = array_values(array_filter(
            $directEmails,
            static fn(string $email): bool => !isset($sentUserEmails[strtolower($email)])
        ));

        if ($remainingDirectEmails !== []) {
            $payload = $this->buildPayload($wf, $transition, $eventKey, $context);
            [$emailSubject, $html, $text] = $this->renderEmailContent(
                $wf,
                $transition,
                $context,
                $payload,
                $dataArray,
                null,
                $customTemplate,
            );

            $ccForMessage = (!$copiesSent && $copies !== []) ? $copies : [];
            $copiesSent = true;

            $this->messageBus->dispatch(
                new WorkflowEmailNotification(
                    $remainingDirectEmails,
                    $emailSubject,
                    $html,
                    $ccForMessage,
                    $text,
                ),
                [new DelayStamp($emailDelay)],
            );
        } elseif (!$copiesSent && $copies !== []) {
            // Aucun destinataire principal n'a reçu de mail (tous opt-out ou liste vide), mais des copies Cc sont configurées
            $payload = $this->buildPayload($wf, $transition, $eventKey, $context);
            [$emailSubject, $html, $text] = $this->renderEmailContent(
                $wf,
                $transition,
                $context,
                $payload,
                $dataArray,
                null,
                $customTemplate,
            );

            $this->messageBus->dispatch(
                new WorkflowEmailNotification(
                    [],
                    $emailSubject,
                    $html,
                    $copies,
                    $text,
                ),
                [new DelayStamp($emailDelay)],
            );
        }

        $this->em->flush();
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function buildPayload(string $wf, string $transition, string $eventKey, array $context, ?User $user = null): array
    {
        $explicitPayload = is_array($context['payload'] ?? null) ? $context['payload'] : [];

        $payload = [
            'workflow' => $wf,
            'transition' => $transition,
            'eventKey' => $eventKey,
        ];

        if (isset($context['subject']) && is_string($context['subject'])) {
            $payload['subject'] = $context['subject'];
        }

        // Extract entity data
        $data = $context['data'] ?? null;
        if ($data instanceof WorkFlowData) {
            if ($data->formation) {
                $payload['formationId'] = $data->formation->getId();
                $payload['formationLabel'] = $data->formation->getDisplay();
                $payload['formationSlug'] = $data->formation->getSlug();
            }
            if ($data->parcours) {
                $payload['parcoursId'] = $data->parcours->getId();
                $payload['parcoursLabel'] = $data->parcours->getLibelle();
            }
            $payload['hasParcours'] = (bool)$data->hasParcours;
            if ($data->composante) {
                $payload['composanteId'] = $data->composante->getId();
                $payload['composanteLabel'] = $data->composante->getLibelle();
            }
            if ($data->dpeParcours) {
                $payload['dpeParcoursId'] = $data->dpeParcours->getId();
            }
            if ($data->fiche) {
                $payload['ficheId'] = $data->fiche->getId();
                $payload['ficheLabel'] = $data->fiche->getLibelle();
            }
            if ($data->changeRf) {
                $payload['changeRfId'] = $data->changeRf->getId();
            }
            if ($data->dpeFormation) {
                $payload['dpeFormationId'] = $data->dpeFormation->getId();
            }
        } elseif ($data instanceof DpeParcours) {
            $payload['dpeParcoursId'] = $data->getId();
            $parcours = $data->getParcours();
            if ($parcours) {
                $payload['parcoursId'] = $parcours->getId();
                $payload['parcoursLabel'] = $parcours->getLibelle();
                $formation = $parcours->getFormation();
                if ($formation) {
                    $payload['formationId'] = $formation->getId();
                    $payload['formationLabel'] = $formation->getDisplay();
                    $payload['formationSlug'] = $formation->getSlug();
                }
            }
        } elseif ($data instanceof Parcours) {
            $payload['parcoursId'] = $data->getId();
            $payload['parcoursLabel'] = $data->getLibelle();
            $formation = $data->getFormation();
            if ($formation) {
                $payload['formationId'] = $formation->getId();
                $payload['formationLabel'] = $formation->getDisplay();
                $payload['formationSlug'] = $formation->getSlug();
            }
        } elseif ($data instanceof Formation) {
            $payload['formationId'] = $data->getId();
            $payload['formationLabel'] = $data->getDisplay();
            $payload['formationSlug'] = $data->getSlug();
        } elseif ($data instanceof FicheMatiere) {
            $payload['ficheId'] = $data->getId();
            $payload['ficheLabel'] = $data->getLibelle();
        } elseif ($data instanceof ChangeRf) {
            $payload['changeRfId'] = $data->getId();
            $formation = $data->getFormation();
            if ($formation) {
                $payload['formationId'] = $formation->getId();
                $payload['formationLabel'] = $formation->getDisplay();
                $payload['formationSlug'] = $formation->getSlug();
            }
        } elseif ($data instanceof DpeFormation) {
            $payload['dpeFormationId'] = $data->getId();
            $formation = $data->getFormation();
            if ($formation) {
                $payload['formationId'] = $formation->getId();
                $payload['formationLabel'] = $formation->getDisplay();
                $payload['formationSlug'] = $formation->getSlug();
            }
        } elseif (is_array($data)) {
            foreach (['formationId', 'formationLabel', 'formationSlug', 'parcoursId', 'parcoursLabel', 'composanteId', 'composanteLabel', 'dpeParcoursId', 'ficheId', 'ficheLabel', 'changeRfId', 'dpeFormationId'] as $k) {
                if (isset($data[$k])) {
                    $payload[$k] = $data[$k];
                }
            }
        }

        // Extract transition context details (e.g. motif, dateConseil, etc.)
        $transitionContext = is_array($context['context'] ?? null) ? $context['context'] : [];
        if (isset($transitionContext['motif']) || isset($transitionContext['argumentaire'])) {
            $payload['motif'] = (string)($transitionContext['motif'] ?? $transitionContext['argumentaire']);
        }
        foreach (['dateConseil', 'dateCfvu', 'datePublication', 'date'] as $dateKey) {
            if (isset($transitionContext[$dateKey])) {
                $val = $transitionContext[$dateKey];
                $payload[$dateKey] = $val instanceof \DateTimeInterface ? $val->format('d/m/Y') : (string)$val;
            }
        }

        // Generate target URL if not provided
        if (!isset($explicitPayload['url'])) {
            $url = null;
            if (!empty($payload['ficheId'])) {
                $url = $this->generateRouteOrFallback('fiche_matiere_v2_modifier', ['id' => $payload['ficheId']], '/fiche-matiere/v2/' . $payload['ficheId'] . '/modifier');
            } elseif (!empty($payload['parcoursId'])) {
                $url = $this->generateRouteOrFallback('parcours_v2_modifier', ['parcours' => $payload['parcoursId']], '/parcours/v2/' . $payload['parcoursId'] . '/modifier');
            } elseif (!empty($payload['formationSlug'])) {
                $url = $this->generateRouteOrFallback('formation_v2_modifier', ['slug' => $payload['formationSlug']], '/formation/v2/' . $payload['formationSlug'] . '/modifier');
            }
            if ($url !== null) {
                $payload['url'] = $url;
            }
        }

        return array_merge($payload, $explicitPayload);
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $dataArray
     * @return array{0: string, 1: string, 2: ?string}
     */
    private function renderEmailContent(
        string         $wf,
        string         $transition,
        array          $context,
        array          $payload,
        array          $dataArray,
        ?User          $user,
        ?EmailTemplate $customTemplate,
    ): array
    {
        $defaultSubject = $context['subject'] ?? '[ORéOF] - ' . $transition;

        if ($customTemplate instanceof EmailTemplate && $this->emailTemplateRenderer !== null) {
            try {
                $rendererContext = array_merge(
                    $dataArray,
                    is_array($context['context'] ?? null) ? $context['context'] : [],
                    [
                        'user' => $user,
                        'url' => $this->resolveEmailUrl($payload),
                    ]
                );
                $variant = !empty($dataArray['hasParcours']) ? 'parcours' : 'parcours_par_defaut';
                $rendered = $this->emailTemplateRenderer->render(
                    $customTemplate,
                    context: $rendererContext,
                    mode: 'runtime',
                    subjectVariant: $variant,
                );

                $subject = trim($rendered['subject']) !== '' ? trim($rendered['subject']) : $defaultSubject;
                $text = trim($rendered['text']) !== '' ? $rendered['text'] : null;

                return [$subject, $rendered['html'], $text];
            } catch (\Throwable $e) {
                $this->logger?->warning('Erreur lors du rendu du template email personnalisé, bascule vers le template par défaut.', [
                    'workflow' => $wf,
                    'transition' => $transition,
                    'templateWorkflow' => $customTemplate->getWorkflow(),
                    'exception' => $e->getMessage(),
                ]);
            }
        }

        $template = $this->resolveTwigTemplatePath($wf, $transition);
        $html = $this->twig->render(
            $template,
            array_merge([
                'user' => $user,
                'wf' => $wf,
                'eventKey' => $transition,
                'payload' => $payload,
                'path' => sprintf('%s/templates/%s', $this->baseDir, $template),
            ], $dataArray, is_array($context['context'] ?? null) ? $context['context'] : [])
        );

        return [$defaultSubject, $html, null];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function resolveEmailUrl(array $payload): ?string
    {
        $existingUrl = is_string($payload['url'] ?? null) && trim($payload['url']) !== ''
            ? trim($payload['url'])
            : null;

        if ($existingUrl !== null && preg_match('#^https?://#i', $existingUrl) === 1) {
            return $existingUrl;
        }

        if ($this->urlGenerator !== null) {
            try {
                $generated = null;
                if (!empty($payload['ficheId'])) {
                    $generated = $this->urlGenerator->generate('fiche_matiere_v2_modifier', ['id' => $payload['ficheId']], UrlGeneratorInterface::ABSOLUTE_URL);
                } elseif (!empty($payload['parcoursId'])) {
                    $generated = $this->urlGenerator->generate('parcours_v2_modifier', ['parcours' => $payload['parcoursId']], UrlGeneratorInterface::ABSOLUTE_URL);
                } elseif (!empty($payload['formationSlug'])) {
                    $generated = $this->urlGenerator->generate('formation_v2_modifier', ['slug' => $payload['formationSlug']], UrlGeneratorInterface::ABSOLUTE_URL);
                }

                if (is_string($generated) && trim($generated) !== '') {
                    return $generated;
                }
            } catch (\Throwable) {
                // Retombe sur l'URL déjà calculée dans le payload
            }
        }

        return $existingUrl;
    }

    private function resolveTwigTemplatePath(string $wf, string $transition): string
    {
        $workflowRoot = sprintf('%s/templates/mails/workflow', $this->baseDir);
        $candidates = array_values(array_unique([$wf, strtolower($wf)]));

        $existingDirs = is_dir($workflowRoot) ? (scandir($workflowRoot) ?: []) : [];

        foreach ($candidates as $dir) {
            if (!in_array($dir, $existingDirs, true)) {
                continue;
            }
            $candidate = sprintf('mails/workflow/%s/%s.html.twig', $dir, $transition);
            if (is_file(sprintf('%s/templates/%s', $this->baseDir, $candidate))) {
                return $candidate;
            }
        }

        return 'mails/workflow/default.html.twig';
    }

    /**
     * @return array<string, mixed>
     */
    private function extractDataArray(mixed $data): array
    {
        if (is_object($data) && method_exists($data, 'toArray')) {
            return (array)$data->toArray();
        }
        if (is_array($data)) {
            return $data;
        }

        return [];
    }

    private function generateRouteOrFallback(string $route, array $params, string $fallback): string
    {
        if ($this->urlGenerator !== null) {
            try {
                return $this->urlGenerator->generate($route, $params);
            } catch (\Throwable) {
                return $fallback;
            }
        }

        return $fallback;
    }

    /**
     * @param mixed $rawEmails
     * @return list<string>
     */
    private function sanitizeEmailList(mixed $rawEmails): array
    {
        if (!is_array($rawEmails)) {
            return [];
        }

        $out = [];
        foreach ($rawEmails as $email) {
            if (!is_string($email)) {
                continue;
            }
            $trimmed = trim($email);
            if ($trimmed !== '' && filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false) {
                $out[strtolower($trimmed)] = $trimmed;
            }
        }

        return array_values($out);
    }

    private function extractTransition(string $eventKey): string
    {
        $parts = explode('.', $eventKey);

        return $parts[count($parts) - 1] ?? 'default';
    }
}
