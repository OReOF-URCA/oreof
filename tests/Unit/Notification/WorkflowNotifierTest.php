<?php

namespace App\Tests\Unit\Notification;

use App\DTO\ResolvedNotificationPreference;
use App\DTO\WorkFlowData;
use App\Entity\Composante;
use App\Entity\DpeParcours;
use App\Entity\EmailTemplate;
use App\Entity\Formation;
use App\Entity\Notification;
use App\Entity\Parcours;
use App\Entity\User;
use App\Entity\UserWorkflowNotificationSetting;
use App\Email\Vars\VariableProviderInterface;
use App\Message\WorkflowEmailNotification;
use App\Notification\NotificationPreferenceResolver;
use App\Notification\WorkflowNotifier;
use App\Repository\EmailTemplateRepository;
use App\Service\EmailTemplateRenderer;
use App\Service\VariableRegistry;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityPolicy;

class WorkflowNotifierTest extends TestCase
{
    private KernelInterface $kernel;
    private EntityManagerInterface $em;
    private NotificationPreferenceResolver $preferenceResolver;
    private MessageBusInterface $messageBus;
    private Environment $twig;
    private UrlGeneratorInterface $urlGenerator;
    private WorkflowNotifier $notifier;

    public function testBuildPayloadWithWorkflowData(): void
    {
        $parcours = $this->createMock(Parcours::class);
        $parcours->method('getId')->willReturn(42);
        $parcours->method('getLibelle')->willReturn('Parcours Informatique');

        $formation = $this->createMock(Formation::class);
        $formation->method('getId')->willReturn(10);
        $formation->method('getDisplay')->willReturn('Licence Informatique');

        $composante = $this->createMock(Composante::class);
        $composante->method('getId')->willReturn(5);
        $composante->method('getLibelle')->willReturn('UFR Sciences');

        $dpe = $this->createMock(DpeParcours::class);
        $dpe->method('getId')->willReturn(99);

        $wfData = $this->createMock(WorkFlowData::class);
        $wfData->parcours = $parcours;
        $wfData->formation = $formation;
        $wfData->composante = $composante;
        $wfData->dpeParcours = $dpe;
        $wfData->fiche = null;
        $wfData->hasParcours = true;

        $this->urlGenerator->method('generate')
            ->with('parcours_v2_modifier', ['parcours' => 42])
            ->willReturn('/parcours/v2/42/modifier');

        $context = [
            'subject' => '[ORéOF] Parcours validé',
            'data' => $wfData,
            'context' => [
                'motif' => 'Validation sans réserve',
                'dateConseil' => new \DateTimeImmutable('2026-11-14'),
            ],
            'payload' => [
                'customKey' => 'customValue',
            ],
        ];

        $payload = $this->notifier->buildPayload('dpeParcours', 'valider_rf', 'workflow.dpeParcours.transition.valider_rf', $context);

        $this->assertSame('dpeParcours', $payload['workflow']);
        $this->assertSame('valider_rf', $payload['transition']);
        $this->assertSame('workflow.dpeParcours.transition.valider_rf', $payload['eventKey']);
        $this->assertSame('[ORéOF] Parcours validé', $payload['subject']);
        $this->assertSame(42, $payload['parcoursId']);
        $this->assertSame('Parcours Informatique', $payload['parcoursLabel']);
        $this->assertSame(10, $payload['formationId']);
        $this->assertSame('Licence Informatique', $payload['formationLabel']);
        $this->assertSame(5, $payload['composanteId']);
        $this->assertSame('UFR Sciences', $payload['composanteLabel']);
        $this->assertSame(99, $payload['dpeParcoursId']);
        $this->assertTrue($payload['hasParcours']);
        $this->assertSame('Validation sans réserve', $payload['motif']);
        $this->assertSame('14/11/2026', $payload['dateConseil']);
        $this->assertSame('/parcours/v2/42/modifier', $payload['url']);
        $this->assertSame('customValue', $payload['customKey']);
    }

    public function testNotifyCreatesInAppNotificationWithPayload(): void
    {
        $repo = $this->createMock(\Doctrine\ORM\EntityRepository::class);
        $repo->method('findOneBy')->willReturn(null);
        $this->em->method('getRepository')->willReturn($repo);

        $user = new User();
        $user->setEmail('test@example.com');
        $pref = (new \App\Entity\UserNotificationPreference())
            ->setUser($user)
            ->setEmailEnabled(false)
            ->setInAppEnabled(true);
        $user->setNotificationPreference($pref);

        $context = [
            'subject' => '[ORéOF] Soumission parcours',
            'payload' => [
                'parcoursId' => 123,
                'parcoursLabel' => 'Parcours Test',
            ],
        ];

        $persistedNotification = null;
        $this->em->expects($this->once())
            ->method('persist')
            ->willReturnCallback(function ($entity) use (&$persistedNotification) {
                if ($entity instanceof Notification) {
                    $persistedNotification = $entity;
                }
            });

        $this->em->expects($this->once())->method('flush');

        $this->notifier->notify([$user], 'workflow.dpeParcours.transition.soumis_parcours', 'dpeParcours', $context);

        $this->assertInstanceOf(Notification::class, $persistedNotification);
        $this->assertSame($user, $persistedNotification->getDestinataire());
        $this->assertSame('notif.dpeParcours.soumis_parcours', $persistedNotification->getTitle());
        $this->assertSame('[ORéOF] Soumission parcours', $persistedNotification->getBody());
        $this->assertIsArray($persistedNotification->getPayload());
        $this->assertSame(123, $persistedNotification->getPayload()['parcoursId']);
        $this->assertSame('Parcours Test', $persistedNotification->getPayload()['parcoursLabel']);
        $this->assertSame('dpeParcours', $persistedNotification->getPayload()['workflow']);
        $this->assertSame('soumis_parcours', $persistedNotification->getPayload()['transition']);
    }

    public function testNotifyDispatchesEmailWithPayloadInTwigContext(): void
    {
        $repo = $this->createMock(\Doctrine\ORM\EntityRepository::class);
        $repo->method('findOneBy')->willReturn(null);
        $this->em->method('getRepository')->willReturn($repo);

        $user = new User();
        $user->setEmail('user@example.com');
        $pref = (new \App\Entity\UserNotificationPreference())
            ->setUser($user)
            ->setEmailEnabled(true)
            ->setInAppEnabled(false);
        $user->setNotificationPreference($pref);

        $renderedContext = null;
        $this->twig->method('render')
            ->willReturnCallback(function ($tpl, $ctx) use (&$renderedContext) {
                $renderedContext = $ctx;
                return '<html>Email body</html>';
            });

        $dispatchedMessage = null;
        $this->messageBus->method('dispatch')
            ->willReturnCallback(function ($msg) use (&$dispatchedMessage) {
                $dispatchedMessage = $msg;
                return new Envelope($msg instanceof Envelope ? $msg->getMessage() : $msg);
            });

        $this->notifier->notify([$user], 'workflow.dpeParcours.transition.valider_rf', 'dpeParcours', [
            'subject' => 'Titre email',
            'payload' => ['custom' => 'val'],
        ]);

        $this->assertInstanceOf(WorkflowEmailNotification::class, $dispatchedMessage);
        $this->assertSame(['user@example.com'], $dispatchedMessage->getRecipients());
        $this->assertSame('Titre email', $dispatchedMessage->getSubject());
        $this->assertSame('val', $renderedContext['payload']['custom'] ?? null);
    }

    public function testNotifyPassesFromPlaceToPreferenceResolverAndHonorsOptOut(): void
    {
        $user = (new User())->setEmail('optout@example.com');
        $setting = (new UserWorkflowNotificationSetting())
            ->setUser($user)
            ->setWorkflow('dpeParcours')
            ->setStep('soumis_parcours')
            ->setTransitionName('valider_rf')
            ->setEmailEnabled(false)
            ->setInAppEnabled(true);

        $repo = $this->createMock(\Doctrine\ORM\EntityRepository::class);
        $repo->method('findOneBy')->willReturnCallback(static function (array $criteria) use ($setting): ?UserWorkflowNotificationSetting {
            if (($criteria['workflow'] ?? null) === 'dpeParcours'
                && ($criteria['step'] ?? null) === 'soumis_parcours'
                && ($criteria['transitionName'] ?? null) === 'valider_rf') {
                return $setting;
            }

            return null;
        });
        $this->em->method('getRepository')->willReturn($repo);

        $this->messageBus->expects($this->never())->method('dispatch');
        $this->em->expects($this->once())->method('persist');
        $this->em->expects($this->once())->method('flush');

        $this->notifier->notify([$user], 'workflow.dpeParcours.transition.valider_rf', 'dpeParcours', [
            'subject' => 'Validation RF',
            'fromPlace' => 'soumis_parcours',
        ]);
    }

    public function testNotifyUsesCustomEmailTemplateOverrideWhenPresent(): void
    {
        $repo = $this->createMock(\Doctrine\ORM\EntityRepository::class);
        $repo->method('findOneBy')->willReturn(null);
        $this->em->method('getRepository')->willReturn($repo);

        $user = (new User())->setEmail('custom@example.com');

        $tpl = (new EmailTemplate())
            ->setWorkflow('dpeParcours_valider_rf')
            ->setUseBaseLayout(false)
            ->setSubject('[Perso] Défaut')
            ->setSubjects(['parcours' => '[Perso Parcours] {{ formation.libelle }}'])
            ->setBodyHtml('<p>Bonjour {{ user.display }}, {{ context.motif }}</p>')
            ->setBodyText('Bonjour {{ user.display }} - {{ context.url }}')
            ->setInAppTitle('[InApp] {{ formation.libelle }}')
            ->setInAppBody('Motif in-app : {{ context.motif }}');

        $emailTemplateRepo = $this->createMock(EmailTemplateRepository::class);
        $emailTemplateRepo->expects($this->once())
            ->method('findOneForWorkflowAndTransition')
            ->with('dpeParcours', 'valider_rf')
            ->willReturn($tpl);

        $providerUser = new class () implements VariableProviderInterface {
            public function getNamespace(): string
            {
                return 'user';
            }

            public function describe(): array
            {
                return [];
            }

            public function previewDefaults(): array
            {
                return [];
            }

            public function provide(array $context): array
            {
                return ['display' => 'Jean Test'];
            }
        };
        $providerFormation = new class () implements VariableProviderInterface {
            public function getNamespace(): string
            {
                return 'formation';
            }

            public function describe(): array
            {
                return [];
            }

            public function previewDefaults(): array
            {
                return [];
            }

            public function provide(array $context): array
            {
                return ['libelle' => 'Licence Info'];
            }
        };
        $providerContext = new class () implements VariableProviderInterface {
            public function getNamespace(): string
            {
                return 'context';
            }

            public function describe(): array
            {
                return [];
            }

            public function previewDefaults(): array
            {
                return [];
            }

            public function provide(array $context): array
            {
                return [
                    'motif' => (string)($context['motif'] ?? ''),
                    'url' => (string)($context['url'] ?? ''),
                ];
            }
        };

        $sandboxTwig = new Environment(new ArrayLoader());
        $sandboxTwig->addExtension(new SandboxExtension(new SecurityPolicy(['if'], ['escape', 'nl2br'], [], [], [])));
        $renderer = new EmailTemplateRenderer($sandboxTwig, new VariableRegistry([$providerUser, $providerFormation, $providerContext]));

        $this->urlGenerator->method('generate')
            ->willReturnCallback(static function (string $route, array $params, int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH): string {
                if ($route === 'parcours_v2_modifier' && $referenceType === UrlGeneratorInterface::ABSOLUTE_URL) {
                    return 'https://oreof.univ-reims.fr/parcours/v2/' . $params['parcours'] . '/modifier';
                }

                return '/parcours/v2/' . ($params['parcours'] ?? 0) . '/modifier';
            });

        $this->twig->expects($this->never())->method('render');

        $persistedNotification = null;
        $this->em->expects($this->once())
            ->method('persist')
            ->willReturnCallback(static function ($entity) use (&$persistedNotification): void {
                if ($entity instanceof Notification) {
                    $persistedNotification = $entity;
                }
            });

        $dispatched = [];
        $this->messageBus->method('dispatch')->willReturnCallback(function ($msg) use (&$dispatched) {
            $dispatched[] = $msg;
            return new Envelope($msg);
        });

        $notifier = new WorkflowNotifier(
            $this->kernel,
            $this->em,
            $this->preferenceResolver,
            $this->messageBus,
            $this->twig,
            $this->urlGenerator,
            $emailTemplateRepo,
            $renderer,
        );

        $notifier->notify([$user], 'workflow.dpeParcours.transition.valider_rf', 'dpeParcours', [
            'subject' => 'Fallback Subject',
            'data' => ['hasParcours' => true, 'parcoursId' => 42],
            'context' => ['motif' => 'Tout est conforme'],
        ]);

        $this->assertCount(1, $dispatched);
        $this->assertSame('[Perso Parcours] Licence Info', $dispatched[0]->getSubject());
        $this->assertSame('<p>Bonjour Jean Test, Tout est conforme</p>', $dispatched[0]->getHtml());
        $this->assertSame('Bonjour Jean Test - https://oreof.univ-reims.fr/parcours/v2/42/modifier', $dispatched[0]->getText());
        $this->assertInstanceOf(Notification::class, $persistedNotification);
        $this->assertSame('[InApp] Licence Info', $persistedNotification->getTitle());
        $this->assertSame('Motif in-app : Tout est conforme', $persistedNotification->getBody());
    }

    public function testNotifyFallsBackToDefaultTemplateWhenCustomTemplateRenderThrows(): void
    {
        $repo = $this->createMock(\Doctrine\ORM\EntityRepository::class);
        $repo->method('findOneBy')->willReturn(null);
        $this->em->method('getRepository')->willReturn($repo);

        $user = (new User())->setEmail('fallback@example.com');

        $brokenTpl = (new EmailTemplate())
            ->setWorkflow('dpeParcours_valider_rf')
            ->setSubject('[Cassé]')
            ->setBodyHtml('{{ unclosed_tag');

        $emailTemplateRepo = $this->createMock(EmailTemplateRepository::class);
        $emailTemplateRepo->expects($this->once())
            ->method('findOneForWorkflowAndTransition')
            ->with('dpeParcours', 'valider_rf')
            ->willReturn($brokenTpl);

        $sandboxTwig = new Environment(new ArrayLoader());
        $sandboxTwig->addExtension(new SandboxExtension(new SecurityPolicy(['if'], ['escape'], [], [], [])));
        $renderer = new EmailTemplateRenderer($sandboxTwig, new VariableRegistry([]));

        $this->twig->expects($this->once())
            ->method('render')
            ->willReturn('<p>Default fallback</p>');

        $dispatched = [];
        $this->messageBus->method('dispatch')->willReturnCallback(function ($msg) use (&$dispatched) {
            $dispatched[] = $msg;
            return new Envelope($msg);
        });

        $notifier = new WorkflowNotifier(
            $this->kernel,
            $this->em,
            $this->preferenceResolver,
            $this->messageBus,
            $this->twig,
            $this->urlGenerator,
            $emailTemplateRepo,
            $renderer,
        );

        $notifier->notify([$user], 'workflow.dpeParcours.transition.valider_rf', 'dpeParcours', [
            'subject' => 'Fallback Subject',
        ]);

        $this->assertCount(1, $dispatched);
        $this->assertSame('Fallback Subject', $dispatched[0]->getSubject());
        $this->assertSame('<p>Default fallback</p>', $dispatched[0]->getHtml());
        $this->assertNull($dispatched[0]->getText());
    }

    public function testNotifyDispatchesDirectEmailsDeduplicatedAndSendsCopiesOnce(): void
    {
        $repo = $this->createMock(\Doctrine\ORM\EntityRepository::class);
        $repo->method('findOneBy')->willReturn(null);
        $this->em->method('getRepository')->willReturn($repo);

        $u1 = (new User())->setEmail('u1@univ.fr');
        $u2 = (new User())->setEmail('u2@univ.fr');

        $this->twig->method('render')->willReturn('<p>Mail</p>');

        $dispatched = [];
        $this->messageBus->method('dispatch')->willReturnCallback(function ($msg) use (&$dispatched) {
            $dispatched[] = $msg;
            return new Envelope($msg);
        });

        $this->notifier->notify([$u1, $u2], 'workflow.dpeParcours.transition.valider_rf', 'dpeParcours', [
            'subject' => 'Test CC',
            'directEmails' => ['U1@univ.fr', 'oreof@univ.fr'],
            'copies' => ['central@univ.fr'],
        ]);

        $this->assertCount(3, $dispatched);
        $this->assertSame(['u1@univ.fr'], $dispatched[0]->getRecipients());
        $this->assertSame(['central@univ.fr'], $dispatched[0]->getCc());

        $this->assertSame(['u2@univ.fr'], $dispatched[1]->getRecipients());
        $this->assertSame([], $dispatched[1]->getCc());

        $this->assertSame(['oreof@univ.fr'], $dispatched[2]->getRecipients());
        $this->assertSame([], $dispatched[2]->getCc());
    }

    public function testNotifyDispatchesCopiesAloneWhenAllPrimaryUsersOptOut(): void
    {
        $user = (new User())->setEmail('u1@univ.fr');
        $pref = (new \App\Entity\UserNotificationPreference())
            ->setUser($user)
            ->setEmailEnabled(false)
            ->setInAppEnabled(false);
        $user->setNotificationPreference($pref);

        $repo = $this->createMock(\Doctrine\ORM\EntityRepository::class);
        $repo->method('findOneBy')->willReturn(null);
        $this->em->method('getRepository')->willReturn($repo);

        $this->twig->method('render')->willReturn('<p>CC only</p>');

        $dispatched = [];
        $this->messageBus->method('dispatch')->willReturnCallback(function ($msg) use (&$dispatched) {
            $dispatched[] = $msg;
            return new Envelope($msg);
        });

        $this->notifier->notify([$user], 'workflow.fiche.transition.reserver_fiche_ses', 'fiche', [
            'subject' => 'Réserve fiche',
            'copies' => ['oreof@univ.fr'],
        ]);

        $this->assertCount(1, $dispatched);
        $this->assertSame([], $dispatched[0]->getRecipients());
        $this->assertSame(['oreof@univ.fr'], $dispatched[0]->getCc());
    }

    public function testNotifyResolvesCaseInsensitiveTwigTemplatePathForChangeRf(): void
    {
        $kernel = $this->createMock(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn(dirname(__DIR__, 3));

        $repo = $this->createMock(\Doctrine\ORM\EntityRepository::class);
        $repo->method('findOneBy')->willReturn(null);
        $this->em->method('getRepository')->willReturn($repo);

        $user = (new User())->setEmail('dpe@univ.fr');

        $renderedTemplate = null;
        $this->twig->expects($this->once())
            ->method('render')
            ->willReturnCallback(function (string $tpl) use (&$renderedTemplate): string {
                $renderedTemplate = $tpl;
                return '<p>OK</p>';
            });

        $this->messageBus->method('dispatch')->willReturnCallback(fn($msg) => new Envelope($msg));

        $notifier = new WorkflowNotifier(
            $kernel,
            $this->em,
            $this->preferenceResolver,
            $this->messageBus,
            $this->twig,
            $this->urlGenerator,
        );

        $notifier->notify([$user], 'workflow.changeRf.transition.valider_ses', 'changeRf', [
            'subject' => 'Changement RF validé SES',
        ]);

        $this->assertSame('mails/workflow/changerf/valider_ses.html.twig', $renderedTemplate);
    }

    protected function setUp(): void
    {
        $this->kernel = $this->createMock(KernelInterface::class);
        $this->kernel->method('getProjectDir')->willReturn('/tmp');

        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->preferenceResolver = new NotificationPreferenceResolver($this->em);
        $this->messageBus = $this->createMock(MessageBusInterface::class);
        $this->twig = $this->createMock(Environment::class);
        $this->urlGenerator = $this->createMock(UrlGeneratorInterface::class);

        $this->notifier = new WorkflowNotifier(
            $this->kernel,
            $this->em,
            $this->preferenceResolver,
            $this->messageBus,
            $this->twig,
            $this->urlGenerator
        );
    }
}
