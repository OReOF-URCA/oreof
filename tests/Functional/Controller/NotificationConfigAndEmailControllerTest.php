<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\ChangeRf;
use App\Entity\Composante;
use App\Entity\EmailTemplate;
use App\Entity\FicheMatiere;
use App\Entity\Formation;
use App\Entity\Mention;
use App\Entity\Notification;
use App\Entity\NotificationListe;
use App\Entity\Parcours;
use App\Entity\Profil;
use App\Entity\User;
use App\Entity\UserProfil;
use App\Entity\UserWorkflowNotificationSetting;
use App\Entity\WorkflowRoleNotificationConfig;
use App\Enums\CentreGestionEnum;
use App\Enums\TypeRfEnum;
use App\Message\WorkflowEmailNotification;
use App\Service\DefaultEmailTemplateLoader;
use App\Service\EmailTemplateRenderer;
use App\Workflow\WorkflowNotificationCatalog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Workflow\WorkflowInterface;
use Twig\Environment;

final class NotificationConfigAndEmailControllerTest extends WebTestCase
{
    public function testNotificationListeRequiresAdminAndDisplaysAllWorkflowsAndProfiles(): void
    {
        $client = static::createClient();
        $client->request('GET', '/administration/notification/liste');
        self::assertResponseStatusCodeSame(Response::HTTP_FOUND);

        $em = $this->loginAdmin($client);
        $profil = (new Profil())
            ->setLibelle('Profil Non-Mailing Test')
            ->setCode('ROLE_TEST_NON_MAILING_' . bin2hex(random_bytes(3)))
            ->setIsMailing(false)
            ->setCentre(CentreGestionEnum::CENTRE_GESTION_ETABLISSEMENT);
        $em->persist($profil);
        $em->flush();

        try {
            $client->request('GET', '/administration/notification/liste');
            self::assertResponseIsSuccessful();

            $html = (string)$client->getResponse()->getContent();
            foreach (array_keys(WorkflowNotificationCatalog::WORKFLOWS) as $wfName) {
                self::assertStringContainsString('data-workflow-name="' . $wfName . '"', $html);
            }
            self::assertStringContainsString('Profil Non-Mailing Test', $html);
            self::assertStringContainsString('/administration/config/email', $html);
        } finally {
            $managed = $em->find(Profil::class, $profil->getId());
            if ($managed instanceof Profil) {
                $em->remove($managed);
                $em->flush();
            }
        }
    }

    public function testNotificationListeMiseAJourIsIdempotentAndComplementValidatesEmails(): void
    {
        $client = static::createClient();
        $em = $this->loginAdmin($client);

        $profil = (new Profil())
            ->setLibelle('Profil Matrix Test')
            ->setCode('ROLE_MATRIX_TEST_' . bin2hex(random_bytes(3)))
            ->setIsMailing(true)
            ->setCentre(CentreGestionEnum::CENTRE_GESTION_FORMATION);
        $em->persist($profil);
        $em->flush();
        $profilId = $profil->getId();

        try {
            $payloadAdd = json_encode([
                'idProfil' => $profilId,
                'workflow' => 'dpeParcoursPublication_publier_offre',
                'value' => true,
            ], JSON_THROW_ON_ERROR);

            $client->request('POST', '/administration/notication/liste/mise-a-jour', server: ['CONTENT_TYPE' => 'application/json'], content: $payloadAdd);
            self::assertResponseIsSuccessful();
            self::assertSame('true', (string)$client->getResponse()->getContent());

            $client->request('POST', '/administration/notication/liste/mise-a-jour', server: ['CONTENT_TYPE' => 'application/json'], content: $payloadAdd);
            self::assertResponseIsSuccessful();

            $rows = $em->getRepository(NotificationListe::class)->findBy([
                'profil' => $profilId,
                'workflow' => 'dpeParcoursPublication',
                'step' => 'publier_offre',
            ]);
            self::assertCount(1, $rows);

            $payloadRemove = json_encode([
                'idProfil' => $profilId,
                'workflow' => 'dpeParcoursPublication_publier_offre',
                'value' => false,
            ], JSON_THROW_ON_ERROR);
            $client->request('POST', '/administration/notication/liste/mise-a-jour', server: ['CONTENT_TYPE' => 'application/json'], content: $payloadRemove);
            self::assertResponseIsSuccessful();

            $rowsAfter = $em->getRepository(NotificationListe::class)->findBy([
                'profil' => $profilId,
                'workflow' => 'dpeParcoursPublication',
                'step' => 'publier_offre',
            ]);
            self::assertCount(0, $rowsAfter);

            // Email invalide -> 422
            $invalidPayload = json_encode([
                'workflow' => 'changeRf',
                'step' => 'valider_conseil',
                'destinataires' => [],
                'copies' => [],
                'customDestinataires' => 'not-an-email',
                'customCopies' => '',
            ], JSON_THROW_ON_ERROR);
            $client->request('POST', '/administration/notification/liste/complement', server: ['CONTENT_TYPE' => 'application/json'], content: $invalidPayload);
            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

            // Configuration valide
            $validPayload = json_encode([
                'workflow' => 'dpeFormation',
                'step' => 'transmettre',
                'destinataires' => [WorkflowNotificationCatalog::RECIPIENT_EMAIL_OREOF],
                'copies' => [WorkflowNotificationCatalog::RECIPIENT_EMAIL_CENTRAL],
                'customDestinataires' => 'direct-test@univ.fr',
                'customCopies' => 'cc-test@univ.fr',
            ], JSON_THROW_ON_ERROR);
            $client->request('POST', '/administration/notification/liste/complement', server: ['CONTENT_TYPE' => 'application/json'], content: $validPayload);
            self::assertResponseIsSuccessful();

            $cfg = $em->getRepository(WorkflowRoleNotificationConfig::class)->findOneBy([
                'workflowName' => 'dpeFormation',
                'placeName' => 'transmettre',
            ]);
            self::assertInstanceOf(WorkflowRoleNotificationConfig::class, $cfg);
            self::assertSame([WorkflowNotificationCatalog::RECIPIENT_EMAIL_OREOF, 'direct-test@univ.fr'], $cfg->getDestinataires());
            self::assertSame([WorkflowNotificationCatalog::RECIPIENT_EMAIL_CENTRAL, 'cc-test@univ.fr'], $cfg->getCopies());
        } finally {
            foreach ($em->getRepository(NotificationListe::class)->findBy(['profil' => $profilId]) as $nl) {
                $em->remove($nl);
            }
            $cfg = $em->getRepository(WorkflowRoleNotificationConfig::class)->findOneBy([
                'workflowName' => 'dpeFormation',
                'placeName' => 'transmettre',
            ]);
            if ($cfg instanceof WorkflowRoleNotificationConfig) {
                $em->remove($cfg);
            }
            $managed = $em->find(Profil::class, $profilId);
            if ($managed instanceof Profil) {
                $em->remove($managed);
            }
            $em->flush();
        }
    }

    public function testConfigEmailNewPrefillsWorkflowAndRendersStimulusAndPreview(): void
    {
        $client = static::createClient();
        $this->loginAdmin($client);

        $crawler = $client->request('GET', '/administration/config/email/new?workflow=dpeParcours_valider_rf');
        self::assertResponseIsSuccessful();

        $html = (string)$client->getResponse()->getContent();
        self::assertStringContainsString('data-controller="email-template"', $html);
        self::assertMatchesRegularExpression('/<option[^>]*value="dpeParcours_valider_rf"[^>]*selected="selected"|<option[^>]*selected="selected"[^>]*value="dpeParcours_valider_rf"/', $html);
        self::assertNotSame('', (string)$crawler->filter('input[name="email_template[subject]"]')->attr('value'));
        self::assertNotSame('', trim($crawler->filter('textarea[name="email_template[bodyHtml]"]')->text()));

        // Endpoint default-template
        $client->request('GET', '/administration/config/email/default-template?workflow=dpeParcours_valider_rf');
        self::assertResponseIsSuccessful();
        $defaultData = json_decode((string)$client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('subject', $defaultData);
        self::assertArrayHasKey('subjectParcours', $defaultData);
        self::assertArrayHasKey('bodyHtml', $defaultData);
        self::assertArrayHasKey('source', $defaultData);

        // Aperçu avec variante parcours, signature ORéOF et détection de faute de frappe
        $client->request('POST', '/administration/config/email/preview/render', [
            'workflow' => 'dpeParcours_valider_rf',
            'subject' => 'Objet défaut {{ formation.display }}',
            'subjectParcours' => 'Objet parcours {{ parcours.libelle }}',
            'bodyHtml' => '<p>Motif : {{ context.motif }} ({{ formaton.display ?? \'\' }})</p>',
            'hasParcours' => '1',
            'useBaseLayout' => '1',
            'overrides' => json_encode(['context' => ['motif' => 'Motif aperçu']], JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        $data = json_decode((string)$client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertStringStartsWith('Objet parcours ', (string)($data['subject'] ?? ''));
        self::assertStringContainsString('Motif aperçu', (string)($data['html'] ?? ''));
        self::assertStringContainsString('ORéOF', (string)($data['html'] ?? ''));
        self::assertNotEmpty($data['warnings'] ?? []);
        self::assertStringContainsString('formaton.display', implode(' ', $data['warnings']));

        // Envoi de test vers l'administrateur connecté
        $client->request('POST', '/administration/config/email/send-test', [
            'workflow' => 'dpeParcours_valider_rf',
            'subject' => 'Objet test {{ formation.display }}',
            'bodyHtml' => '<p>Test envoi pour {{ user.fullName }}</p>',
            'useBaseLayout' => '1',
        ]);
        self::assertResponseIsSuccessful();
        $testSendData = json_decode((string)$client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($testSendData['ok'] ?? false);
        self::assertSame('admin-notif-cfg@univ-test.fr', $testSendData['recipient'] ?? null);

        // Preview avec syntaxe Twig invalide -> 422 JSON
        $client->request('POST', '/administration/config/email/preview/render', [
            'workflow' => 'dpeParcours_valider_rf',
            'subject' => 'Objet {{ formation.display',
            'bodyHtml' => '<p>Test</p>',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $errorData = json_decode((string)$client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('error', $errorData);
    }

    public function testAllDefaultWorkflowTemplatesRenderCleanlyInSandbox(): void
    {
        static::bootKernel();
        $container = static::getContainer();
        /** @var WorkflowNotificationCatalog $catalog */
        $catalog = $container->get(WorkflowNotificationCatalog::class);
        /** @var DefaultEmailTemplateLoader $loader */
        $loader = $container->get(DefaultEmailTemplateLoader::class);
        /** @var EmailTemplateRenderer $renderer */
        $renderer = $container->get(EmailTemplateRenderer::class);
        /** @var Environment $twig */
        $twig = $container->get(Environment::class);

        $composante = (new Composante())->setLibelle('UFR Test');
        $formation = (new Formation())
            ->setMention((new Mention())->setLibelle('Formation Test'))
            ->setSlug('formation-test')
            ->setComposantePorteuse($composante);
        $parcours = (new Parcours())
            ->setLibelle('Parcours Test')
            ->setFormation($formation);
        (new \ReflectionProperty(Parcours::class, 'id'))->setValue($parcours, 42);
        $fiche = (new FicheMatiere())->setLibelle('Algorithmique Test');
        (new \ReflectionProperty(FicheMatiere::class, 'id'))->setValue($fiche, 42);
        $demande = (new ChangeRf())->setTypeRf(TypeRfEnum::RF);

        $count = 0;
        foreach ($catalog->getWorkflowsWithTransitions() as $wfName => $wfData) {
            foreach ($wfData['transitions'] as $tName => $tData) {
                $count++;
                $key = $tData['key'];
                $loaded = $loader->loadForKey($key);
                self::assertNotSame('mails/workflow/default.html.twig', $loaded['source'], $key);

                $tpl = (new EmailTemplate())
                    ->setWorkflow($key)
                    ->setSubject($loaded['subject'])
                    ->setSubjects([
                        'parcours' => $loaded['subjectParcours'],
                        'parcours_par_defaut' => $loaded['subjectParcoursDefaut'],
                    ])
                    ->setBodyHtml($loaded['bodyHtml']);

                $rendered = $renderer->render($tpl, mode: 'preview');
                self::assertNotSame('', $rendered['subject'], $key);
                self::assertNotSame('', $rendered['html'], $key);
                self::assertSame([], $renderer->findUnknownVariables($tpl), $key);

                // Vérifier également le rendu Twig runtime natif (y compris user = null pour directEmails / Cc)
                $runtimeHtml = $twig->render($loaded['source'], [
                    'user' => null,
                    'wf' => $wfName,
                    'eventKey' => $tName,
                    'hasParcours' => true,
                    'parcours' => $parcours,
                    'composante' => $composante,
                    'formation' => $formation,
                    'fiche' => $fiche,
                    'demande' => $demande,
                    'motif' => 'Précision de test',
                    'date' => new \DateTimeImmutable('2026-06-15'),
                    'dateCfvu' => new \DateTimeImmutable('2026-06-15'),
                    'dateConseil' => new \DateTimeImmutable('2026-06-15'),
                    'acceptationDirecte' => true,
                    'payload' => ['url' => 'https://oreof.univ-reims.fr/'],
                ]);
                self::assertNotSame('', trim($runtimeHtml), $key);
            }
        }

        self::assertSame(70, $count);
    }

    public function testConfigEmailCrudValidationAndDeleteWork(): void
    {
        $client = static::createClient();
        $em = $this->loginAdmin($client);
        $workflowKey = 'dpeParcours_valider_rf';

        $existing = $em->getRepository(EmailTemplate::class)->findOneBy(['workflow' => $workflowKey]);
        if ($existing instanceof EmailTemplate) {
            $em->remove($existing);
            $em->flush();
        }

        try {
            // 1. Création invalide (syntaxe Twig cassée + tag interdit par sandbox) -> 422
            $client->request('GET', '/administration/config/email/new?workflow=' . $workflowKey);
            self::assertResponseIsSuccessful();

            $client->request('POST', '/administration/config/email/new', [
                'email_template' => [
                    'workflow' => $workflowKey,
                    'isActive' => '1',
                    'useBaseLayout' => '1',
                    'subject' => 'Objet valide',
                    'subjectParcours' => '',
                    'subjectParcoursDefaut' => '',
                    'bodyHtml' => '{% for i in 1..3 %}{{ i }}{% endfor %}',
                    'bodyText' => 'Texte brut',
                ],
            ]);
            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
            self::assertStringContainsString('Template Twig invalide', (string)$client->getResponse()->getContent());
            self::assertNull($em->getRepository(EmailTemplate::class)->findOneBy(['workflow' => $workflowKey]));

            // 2. Création valide -> redirection vers la liste
            $client->request('POST', '/administration/config/email/new', [
                'email_template' => [
                    'workflow' => $workflowKey,
                    'isActive' => '1',
                    'useBaseLayout' => '1',
                    'subject' => 'Objet {{ formation.display }}',
                    'subjectParcours' => 'Objet parcours {{ parcours.libelle }}',
                    'subjectParcoursDefaut' => 'Objet défaut {{ formation.display }}',
                    'bodyHtml' => '<p>Bonjour {{ user.fullName }}</p>',
                    'bodyText' => 'Bonjour {{ user.fullName }}',
                    'inAppTitle' => '[Perso] {{ parcours.libelle }}',
                    'inAppBody' => 'Notif perso {{ formation.display }}',
                ],
            ]);
            self::assertResponseRedirects('/administration/config/email/');

            $em->clear();
            $created = $em->getRepository(EmailTemplate::class)->findOneBy(['workflow' => $workflowKey]);
            self::assertInstanceOf(EmailTemplate::class, $created);
            self::assertTrue($created->isActive());
            self::assertTrue($created->isUseBaseLayout());
            self::assertSame([
                'parcours' => 'Objet parcours {{ parcours.libelle }}',
                'parcours_par_defaut' => 'Objet défaut {{ formation.display }}',
            ], $created->getSubjects());
            self::assertSame('[Perso] {{ parcours.libelle }}', $created->getInAppTitle());
            $createdId = $created->getId();

            // 2b. Édition valide
            $client->request('GET', '/administration/config/email/' . $createdId . '/edit');
            self::assertResponseIsSuccessful();
            $client->request('POST', '/administration/config/email/' . $createdId . '/edit', [
                'email_template' => [
                    'workflow' => $workflowKey,
                    'isActive' => '1',
                    'subject' => 'Objet MAJ {{ formation.display }}',
                    'subjectParcours' => 'Objet parcours MAJ {{ parcours.libelle }}',
                    'subjectParcoursDefaut' => '',
                    'bodyHtml' => '<p>Bonjour MAJ {{ user.fullName }}</p>',
                    'bodyText' => 'Bonjour MAJ {{ user.fullName }}',
                    'inAppTitle' => '[Perso MAJ] {{ parcours.libelle }}',
                    'inAppBody' => '',
                ],
            ]);
            self::assertResponseRedirects('/administration/config/email/');

            $em->clear();
            $updated = $em->find(EmailTemplate::class, $createdId);
            self::assertInstanceOf(EmailTemplate::class, $updated);
            self::assertFalse($updated->isUseBaseLayout());
            self::assertSame(['parcours' => 'Objet parcours MAJ {{ parcours.libelle }}'], $updated->getSubjects());

            // 3. Index expose _method=DELETE + statut Actif + toggle Brouillon
            $indexCrawler = $client->request('GET', '/administration/config/email/');
            self::assertResponseIsSuccessful();
            self::assertSame('DELETE', $indexCrawler->filter('form[action$="/' . $createdId . '"] input[name="_method"]')->attr('value'));
            self::assertStringContainsString('Actif', (string)$client->getResponse()->getContent());

            $toggleToken = (string)$indexCrawler->filter('form[action$="/' . $createdId . '/toggle"] input[name="_token"]')->attr('value');
            self::assertNotSame('', $toggleToken);
            $client->request('POST', '/administration/config/email/' . $createdId . '/toggle', [
                '_token' => $toggleToken,
            ]);
            self::assertResponseRedirects('/administration/config/email/');
            $client->followRedirect();
            self::assertStringContainsString('brouillon', (string)$client->getResponse()->getContent());

            $em->clear();
            $toggled = $em->find(EmailTemplate::class, $createdId);
            self::assertInstanceOf(EmailTemplate::class, $toggled);
            self::assertFalse($toggled->isActive());
            $tplRepo = $em->getRepository(EmailTemplate::class);
            self::assertNull($tplRepo->findOneForWorkflowAndTransition('dpeParcours', 'valider_rf'));
            self::assertNotNull($tplRepo->findOneForWorkflowAndTransition('dpeParcours', 'valider_rf', onlyActive: false));

            $listeCrawler = $client->request('GET', '/administration/notification/liste');
            self::assertResponseIsSuccessful();
            $listeHtml = (string)$client->getResponse()->getContent();
            self::assertStringContainsString('Personnalisé · Brouillon', $listeHtml);
            self::assertGreaterThan(0, $listeCrawler->filter('[data-notification-liste-target="emptyRow"]')->count());

            // 4. Tentative de doublon via POST direct sur /new -> 422 UniqueEntity
            $client->request('POST', '/administration/config/email/new', [
                'email_template' => [
                    'workflow' => $workflowKey,
                    'isActive' => '1',
                    'useBaseLayout' => '1',
                    'subject' => 'Doublon',
                    'subjectParcours' => '',
                    'subjectParcoursDefaut' => '',
                    'bodyHtml' => '<p>Doublon</p>',
                    'bodyText' => '',
                ],
            ]);
            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

            // 5. Suppression via le formulaire de l'index (POST + _method=DELETE)
            $deleteToken = (string)$indexCrawler->filter('form[action$="/' . $createdId . '"] input[name="_token"]')->attr('value');
            $client->request('POST', '/administration/config/email/' . $createdId, [
                '_method' => 'DELETE',
                '_token' => $deleteToken,
            ]);
            self::assertResponseRedirects('/administration/config/email/');
            $em->clear();
            self::assertNull($em->find(EmailTemplate::class, $createdId));
        } finally {
            $leftover = $em->getRepository(EmailTemplate::class)->findOneBy(['workflow' => $workflowKey]);
            if ($leftover instanceof EmailTemplate) {
                $em->remove($leftover);
                $em->flush();
            }
        }
    }

    public function testWorkflowTransitionUsesConfiguredRecipientsCustomTemplateAndUserPreference(): void
    {
        $client = static::createClient();
        $em = $this->loginAdmin($client);
        $container = static::getContainer();

        $em->getConnection()->executeStatement("DELETE FROM messenger_messages WHERE queue_name = 'emails'");

        $composante = (new Composante())->setLibelle('UFR Test Notif');
        $mention = (new Mention())->setLibelle('Licence Test Notif');
        $formation = (new Formation())->setMention($mention)->setSlug('licence-test-notif-' . bin2hex(random_bytes(3)))->setComposantePorteuse($composante);

        $profil = (new Profil())
            ->setLibelle('Profil Notif Transition')
            ->setCode('ROLE_NOTIF_TRANS_' . bin2hex(random_bytes(3)))
            ->setIsMailing(false)
            ->setCentre(CentreGestionEnum::CENTRE_GESTION_COMPOSANTE);

        $userDefault = (new User())
            ->setUsername('notif-user-1-' . bin2hex(random_bytes(3)))
            ->setEmail('notif1@univ-test.fr')
            ->setRoles(['ROLE_USER']);
        $userDefault->setNom('Notif');
        $userDefault->setPrenom('One');

        $userOptOut = (new User())
            ->setUsername('notif-user-2-' . bin2hex(random_bytes(3)))
            ->setEmail('notif2@univ-test.fr')
            ->setRoles(['ROLE_USER']);
        $userOptOut->setNom('Notif');
        $userOptOut->setPrenom('Two');

        $up1 = (new UserProfil())->setUser($userDefault)->setProfil($profil)->setComposante($composante);
        $up2 = (new UserProfil())->setUser($userOptOut)->setProfil($profil)->setComposante($composante);

        $optOutSetting = (new UserWorkflowNotificationSetting())
            ->setUser($userOptOut)
            ->setWorkflow('changeRf')
            ->setStep('soumis_conseil')
            ->setTransitionName('valider_conseil')
            ->setEmailEnabled(false)
            ->setInAppEnabled(false);

        $changeRf = (new ChangeRf())
            ->setFormation($formation)
            ->setTypeRf(TypeRfEnum::RF)
            ->setDateDemande(new \DateTime())
            ->setEtatDemande(['soumis_conseil' => 1]);

        $em->persist($composante);
        $em->persist($mention);
        $em->persist($formation);
        $em->persist($profil);
        $em->persist($userDefault);
        $em->persist($userOptOut);
        $em->persist($up1);
        $em->persist($up2);
        $em->persist($optOutSetting);
        $em->persist($changeRf);
        $em->flush();

        $nl = (new NotificationListe())
            ->setProfil($profil)
            ->setWorkflow('changeRf')
            ->setStep('valider_conseil');
        $em->persist($nl);

        $existingCfg = $em->getRepository(WorkflowRoleNotificationConfig::class)->findOneBy([
            'workflowName' => 'changeRf',
            'placeName' => 'valider_conseil',
        ]);
        $prevDest = $existingCfg?->getDestinataires();
        $prevCopies = $existingCfg?->getCopies();

        $cfg = $existingCfg ?? (new WorkflowRoleNotificationConfig())->setWorkflowName('changeRf')->setPlaceName('valider_conseil');
        $cfg->setDestinataires(['direct-configured@univ-test.fr']);
        $cfg->setCopies(['cc-configured@univ-test.fr']);
        $em->persist($cfg);

        $existingTpl = $em->getRepository(EmailTemplate::class)->findOneBy(['workflow' => 'changeRf_valider_conseil']);
        $createdTpl = null;
        if (!$existingTpl instanceof EmailTemplate) {
            $createdTpl = (new EmailTemplate())
                ->setWorkflow('changeRf_valider_conseil')
                ->setSubject('[Custom] Changement RF {{ formation.display }}')
                ->setBodyHtml('<p>Custom HTML pour {{ formation.display }}</p>');
            $em->persist($createdTpl);
        }

        $em->flush();

        try {
            $wf = $container->get(WorkflowNotificationCatalog::class)->getWorkflow('changeRf');
            self::assertInstanceOf(WorkflowInterface::class, $wf);
            $wf->apply($changeRf, 'valider_conseil', ['date' => new \DateTime('2026-12-10')]);
            $em->flush();

            // 1) In-app notification : userDefault oui, userOptOut non
            $notifDefault = $em->getRepository(Notification::class)->findBy(['destinataire' => $userDefault]);
            $notifOptOut = $em->getRepository(Notification::class)->findBy(['destinataire' => $userOptOut]);
            self::assertCount(1, $notifDefault);
            self::assertCount(0, $notifOptOut);

            // 2) Emails en file Messenger async_email (y compris les messages différés par DelayStamp)
            /** @var \Symfony\Component\Messenger\Transport\Serialization\SerializerInterface $serializer */
            $serializer = $container->get('messenger.default_serializer');
            $rows = $em->getConnection()->fetchAllAssociative("SELECT body, headers FROM messenger_messages WHERE queue_name = 'emails'");
            self::assertNotEmpty($rows);

            $messages = [];
            foreach ($rows as $row) {
                $headers = is_string($row['headers'] ?? null) && $row['headers'] !== ''
                    ? (json_decode($row['headers'], true, 512, JSON_THROW_ON_ERROR) ?: [])
                    : [];
                $envelope = $serializer->decode([
                    'body' => (string)$row['body'],
                    'headers' => $headers,
                ]);
                $msg = $envelope->getMessage();
                if ($msg instanceof WorkflowEmailNotification) {
                    $messages[] = $msg;
                }
            }

            $allRecipients = [];
            $allCc = [];
            foreach ($messages as $msg) {
                array_push($allRecipients, ...$msg->getRecipients());
                array_push($allCc, ...$msg->getCc());
                if ($createdTpl !== null) {
                    self::assertStringContainsString('[Custom] Changement RF', $msg->getSubject());
                    self::assertStringContainsString('Custom HTML pour', $msg->getHtml());
                }
            }

            self::assertContains('notif1@univ-test.fr', $allRecipients);
            self::assertNotContains('notif2@univ-test.fr', $allRecipients);
            self::assertContains('direct-configured@univ-test.fr', $allRecipients);
            self::assertSame(['cc-configured@univ-test.fr'], $allCc);
        } finally {
            $em->getConnection()->executeStatement("DELETE FROM messenger_messages WHERE queue_name = 'emails'");
            foreach ($em->getRepository(Notification::class)->findBy(['destinataire' => [$userDefault, $userOptOut]]) as $n) {
                $em->remove($n);
            }
            $em->remove($optOutSetting);
            $em->remove($nl);
            $em->remove($up1);
            $em->remove($up2);
            $em->remove($changeRf);
            $em->remove($formation);
            $em->remove($mention);
            $em->remove($composante);
            $em->remove($profil);
            $em->remove($userDefault);
            $em->remove($userOptOut);
            if ($createdTpl instanceof EmailTemplate) {
                $em->remove($createdTpl);
            }
            if ($existingCfg instanceof WorkflowRoleNotificationConfig) {
                $existingCfg->setDestinataires($prevDest ?? []);
                $existingCfg->setCopies($prevCopies ?? []);
            } else {
                $em->remove($cfg);
            }
            $em->flush();
        }
    }

    private function loginAdmin(KernelBrowser $client): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $admin = $em->getRepository(User::class)->findOneBy(['username' => 'admin-test-notif-cfg']);
        if (!$admin instanceof User) {
            $admin = (new User())
                ->setUsername('admin-test-notif-cfg')
                ->setEmail('admin-notif-cfg@univ-test.fr')
                ->setRoles(['ROLE_ADMIN']);
            $admin->setNom('Admin');
            $admin->setPrenom('NotifConfig');
            $em->persist($admin);
            $em->flush();
        }

        $client->loginUser($admin);

        return $em;
    }
}
